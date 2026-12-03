<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\PekanEfektif;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzPackage;
use App\Models\TahfidzSetoran;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\TahfidzSetoranTarget;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nilai akhir dihitung otomatis dari jumlah kesalahan, dan pekan setoran
 * mengikuti pekan efektif tanpa melompat pekan yang terlewat.
 */
class TahfidzNilaiPekanOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private TahfidzGroup $group;

    private User $guru;

    private Student $santri;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Sekolah Uji Nilai', 'code' => 'SCH-THF-NIL',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '90909091', 'name' => 'Sekolah Uji Nilai',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        $this->guru = User::create([
            'name' => 'Guru Nilai', 'email' => 'nilai@test.local',
            'username' => 'nilai'.uniqid(), 'password' => bcrypt('secret'), 'is_active' => true,
        ]);
        GtkEmployment::create([
            'user_id' => $this->guru->id, 'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'status_kepegawaian' => 'Tetap', 'jabatan' => 'Guru Tahfidz',
        ]);
        $this->guru->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        $this->group = TahfidzGroup::create([
            'work_unit_id' => $unit->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah Nilai', 'code' => 'NIL-01', 'gender' => 'putra',
            'teacher_id' => $this->guru->id, 'is_active' => true,
        ]);

        $this->santri = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Nilai',
            'gender' => 'L', 'status' => 'active',
            'join_date' => '2026-07-01', 'entry_year' => '2026',
        ]);

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $this->group->id,
            'student_id' => $this->santri->id,
            'academic_year_id' => $this->year->id,
            'join_date' => '2026-07-01', 'status' => 'aktif',
        ]);
    }

    private function pekan(int $minggu, string $mulai, string $selesai, string $jenis = PekanEfektif::JENIS_EFEKTIF): void
    {
        PekanEfektif::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 1,
            'minggu_ke' => $minggu,
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
            'jenis' => $jenis,
        ]);
    }

    public function test_nilai_akhir_otomatis_dari_jumlah_kesalahan(): void
    {
        // 100 - (2 x 4 Jali) - (1 x 6 Khofi) = 86
        $this->actingAs($this->guru)->post(route('user.tahfidz.setoran.store', ['userId' => $this->guru->id]), [
            'tahfidz_group_id' => $this->group->id,
            'student_id' => $this->santri->id,
            'setoran_date' => now()->toDateString(),
            'setoran_type' => 'ziyadah',
            'surah_start_name' => 'Al-Fatihah',
            'ayat_start' => 1,
            'hasil_hafalan' => 40,
            'khofi' => 6,
            'jali' => 4,
            'nilai_setoran' => 10,
            'status' => 'lulus',
        ])->assertRedirect();

        $this->assertSame('86.00', (string) TahfidzSetoran::firstOrFail()->nilai_setoran);
    }

    public function test_nilai_akhir_tidak_pernah_negatif(): void
    {
        $this->assertSame(0.0, TahfidzSetoran::nilaiDariKesalahan(60, 0));
        $this->assertSame(0.0, TahfidzSetoran::nilaiDariKesalahan(0, 150));
        $this->assertSame(100.0, TahfidzSetoran::nilaiDariKesalahan(0, 0));
    }

    public function test_pekan_mengikuti_pekan_efektif_dan_tidak_melompat(): void
    {
        $service = app(TahfidzSetoranTarget::class);

        $this->pekan(1, '2026-07-06', '2026-07-11');
        $this->pekan(2, '2026-07-13', '2026-07-18');
        $this->pekan(3, '2026-07-20', '2026-07-25', PekanEfektif::JENIS_LIBUR);
        $this->pekan(4, '2026-07-27', '2026-08-01');

        // Tanggal di pekan efektif ke-2.
        $this->assertSame(2, $service->pekanSetoranBaru($this->santri->id, $this->group->id, $this->year->id, $this->school->id, '2026-07-15'));

        // Tanggal jatuh di pekan libur: tetap pekan efektif terakhir (2), tidak loncat ke 4.
        $this->assertSame(2, $service->pekanSetoranBaru($this->santri->id, $this->group->id, $this->year->id, $this->school->id, '2026-07-22'));

        // Hingga pekan 4, karena itu pekan efektif terakhir yang sudah disusun.
        $this->assertSame(4, $service->pekanSetoranBaru($this->santri->id, $this->group->id, $this->year->id, $this->school->id, '2026-07-29'));
    }

    public function test_pekan_terakhir_dipertahankan_bila_pekan_efektif_belum_disusun(): void
    {
        $service = app(TahfidzSetoranTarget::class);

        TahfidzSetoran::create([
            'student_id' => $this->santri->id,
            'teacher_id' => $this->guru->id,
            'tahfidz_group_id' => $this->group->id,
            'academic_year_id' => $this->year->id,
            'setoran_date' => '2026-08-03',
            'setoran_type' => 'ziyadah',
            'week_number' => 5,
            'status' => 'lulus',
        ]);

        $this->assertSame(5, $service->pekanSetoranBaru($this->santri->id, $this->group->id, $this->year->id, $this->school->id, '2026-08-10'));
    }
}
