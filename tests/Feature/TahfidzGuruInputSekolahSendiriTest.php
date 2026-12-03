<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\GtkWorkUnit;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzPackage;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\TahfidzAccess;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guru tahfidz tanpa halaqah sendiri — atau yang santrinya berasal dari
 * halaqah guru lain — tetap harus bisa menginput setoran selama santri itu
 * ada di satuan pendidikan tempat ia bertugas.
 *
 * Penempatan sekolah dibaca dari unit kerja (gtk_work_unit); kolom
 * gtk_employments.school_id kosong pada seluruh data produksi.
 */
class TahfidzGuruInputSekolahSendiriTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $guruTahfidz;

    private User $guruLain;

    private TahfidzGroup $group;

    private Student $santri;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['impersonate_role'] as $permission) {
            \App\Models\Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $unit = WorkUnit::create([
            'name' => 'SD IT Uji Sekolah Sendiri', 'code' => 'SD-SND',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '12312312', 'name' => 'SD IT Uji Sekolah Sendiri',
        ]);

        $year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 1, 'name' => 'Kelas 1',
            'fase' => 'A', 'is_active' => true,
        ]);

        $studyGroup = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'name' => '1A', 'code' => '1A', 'is_active' => true,
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        $this->guruLain = User::create([
            'name' => 'Guru Halaqah Lain', 'email' => 'guru.lain@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        GtkEmployment::create([
            'user_id' => $this->guruLain->id, 'school_id' => $this->school->id,
            'jenis_gtk' => 'guru', 'jabatan' => 'Guru Tahfidz', 'status_kepegawaian' => 'tetap',
        ]);

        // Kasus nyata produksi: jabatan Guru Tahfidz tercatat, school_id kosong,
        // penempatan hanya ada di gtk_work_unit.
        $this->guruTahfidz = User::create([
            'name' => 'Guru Tahfidz Tanpa Halaqah', 'email' => 'guru.tanpa.halaqah@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        GtkEmployment::create([
            'user_id' => $this->guruTahfidz->id,
            'jenis_gtk' => 'guru', 'jabatan' => 'Guru Tahfidz', 'status_kepegawaian' => 'tetap',
        ]);
        $this->guruTahfidz->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        GtkWorkUnit::create([
            'user_id' => $this->guruTahfidz->id, 'work_unit_id' => $unit->id,
            'jabatan' => 'Guru Tahfidz', 'is_primary' => true,
        ]);

        $this->group = TahfidzGroup::create([
            'work_unit_id' => $unit->id, 'school_id' => $this->school->id,
            'study_group_id' => $studyGroup->id, 'academic_year_id' => $year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah 1A', 'code' => '1A-SND', 'gender' => 'putri',
            'teacher_id' => $this->guruLain->id, 'is_active' => true,
        ]);

        $this->santri = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Uji Sendiri',
            'nisn' => '1111111111', 'nis' => 'S-1', 'gender' => 'P', 'status' => 'active',
        ]);

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $this->group->id, 'student_id' => $this->santri->id,
            'academic_year_id' => $year->id, 'join_date' => '2026-07-01', 'status' => 'aktif',
        ]);
    }

    public function test_guru_tahfidz_sekolah_sama_boleh_input_halaqah_guru_lain(): void
    {
        $access = app(TahfidzAccess::class);

        $this->assertTrue($access->isTahfidzTeacher($this->guruTahfidz));
        $this->assertTrue(
            $access->canInputSetoran($this->guruTahfidz, $this->group),
            'Guru tahfidz harus dapat menginput setoran halaqah di sekolahnya sendiri.'
        );
    }

    public function test_halaman_input_tidak_menampilkan_peringatan_hanya_lihat(): void
    {
        $response = $this->actingAs($this->guruTahfidz)
            ->get(route('user.tahfidz.input.index', [
                'userId' => $this->guruTahfidz->id,
                'student_id' => $this->santri->id,
            ]));

        $response->assertOk();
        $response->assertDontSee('hanya dapat melihat riwayat santri ini');
    }

    public function test_setoran_dari_guru_tahfidz_sekolah_sama_tersimpan(): void
    {
        $this->actingAs($this->guruTahfidz)
            ->post(route('user.tahfidz.setoran.store', ['userId' => $this->guruTahfidz->id]), [
                'tahfidz_group_id' => $this->group->id,
                'student_id' => $this->santri->id,
                'setoran_date' => '2026-12-04',
                'setoran_type' => 'ziyadah',
                'juz' => 1,
                'status' => 'lulus',
                'return_to' => 'input',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tahfidz_setorans', [
            'student_id' => $this->santri->id,
            'teacher_id' => $this->guruTahfidz->id,
        ]);
    }

    public function test_dropdown_santri_hanya_dari_sekolah_guru(): void
    {
        $unitLain = WorkUnit::create([
            'name' => 'SD IT Sekolah Lain', 'code' => 'SD-LAIN',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);
        $sekolahLain = School::create([
            'work_unit_id' => $unitLain->id, 'npsn' => '99999999', 'name' => 'SD IT Sekolah Lain',
        ]);
        $santriLain = Student::create([
            'school_id' => $sekolahLain->id, 'name' => 'Santri Sekolah Lain',
            'nisn' => '2222222222', 'nis' => 'X-1', 'gender' => 'L', 'status' => 'active',
        ]);

        $response = $this->actingAs($this->guruTahfidz)
            ->get(route('user.tahfidz.input.index', ['userId' => $this->guruTahfidz->id]));

        $response->assertOk();
        $response->assertSee('Santri Uji Sendiri');
        $response->assertDontSee('Santri Sekolah Lain');
        $this->assertNotNull($santriLain);
    }

    public function test_guru_tahfidz_sekolah_lain_tetap_ditolak(): void
    {
        $unitLain = WorkUnit::create([
            'name' => 'SMP IT Lain', 'code' => 'SMP-LAIN',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $guruAsing = User::create([
            'name' => 'Guru Tahfidz Sekolah Lain', 'email' => 'guru.asing@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        GtkEmployment::create([
            'user_id' => $guruAsing->id,
            'jenis_gtk' => 'guru', 'jabatan' => 'Guru Tahfidz', 'status_kepegawaian' => 'tetap',
        ]);
        GtkWorkUnit::create([
            'user_id' => $guruAsing->id, 'work_unit_id' => $unitLain->id,
            'jabatan' => 'Guru Tahfidz', 'is_primary' => true,
        ]);

        $this->assertFalse(
            app(TahfidzAccess::class)->canInputSetoran($guruAsing, $this->group),
            'Guru tahfidz tidak boleh menginput halaqah di sekolah lain.'
        );
    }
}
