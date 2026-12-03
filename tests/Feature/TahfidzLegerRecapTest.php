<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzStudentTarget;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\Tahfidz\TahfidzLegerRecap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rekap leger tahfidz: baris → halaman (15 baris Mushaf Madinah), juz otomatis,
 * pekan dari isian guru, dan NPT STS (Juli–September) vs NPT SAS (Juli–November).
 */
class TahfidzLegerRecapTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private TahfidzGroup $group;

    private TeacherAdminBook $book;

    private string $studentId;

    private TahfidzLegerRecap $recap;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create([
            'name' => 'Unit Leger', 'code' => 'ULG', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);
        $this->school = School::create(['work_unit_id' => $unit->id, 'npsn' => '90909099', 'name' => 'Sekolah Leger']);
        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-13', 'end_date' => '2026-12-18',
        ]);

        $guru = User::create([
            'name' => 'Guru Leger', 'email' => 'guru.leger@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $this->group = TahfidzGroup::create([
            'work_unit_id' => $unit->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'name' => 'Halaqah Leger',
            'gender' => 'putra',
            'teacher_id' => $guru->id,
            'is_active' => true,
        ]);

        $student = Student::create([
            'school_id' => $this->school->id,
            'name' => 'Santri Leger',
            'gender' => 'L',
            'status' => 'active',
        ]);
        $this->studentId = $student->id;
        $this->book = new TeacherAdminBook([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
        ]);

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $this->group->id,
            'student_id' => $this->studentId,
            'academic_year_id' => $this->year->id,
            'join_date' => '2026-07-13',
            'status' => 'aktif',
        ]);

        $this->recap = app(TahfidzLegerRecap::class);
    }

    public function test_setoran_dihitung_per_baris_dengan_15_baris_per_halaman(): void
    {
        // Satu halaman penuh: 15 baris.
        $this->assertSame(1.0, $this->recap->achievedPages(collect([
            $this->setoran('2026-08-03', ['jumlah_baris' => 15]),
        ])));

        // Tiga baris di tengah halaman = 0,20 halaman.
        $this->assertSame(0.2, $this->recap->achievedPages(collect([
            $this->setoran('2026-08-03', ['jumlah_baris' => 3]),
        ])));

        // Tanpa jumlah_baris: dihitung dari posisi awal/akhir Mushaf Madinah.
        // Halaman 6 baris 1 → halaman 7 baris 5 = 15 + 5 = 20 baris.
        $this->assertSame(20, $this->recap->lines($this->setoran('2026-08-03', [
            'halaman_start' => 6, 'baris_start' => 1,
            'halaman_end' => 7, 'baris_end' => 5,
        ])));
    }

    public function test_setoran_tidak_lulus_tidak_menambah_capaian(): void
    {
        $pages = $this->recap->achievedPages(collect([
            $this->setoran('2026-08-03', ['jumlah_baris' => 30, 'status' => 'ulang']),
        ]));

        $this->assertSame(0.0, $pages);
    }

    public function test_juz_dihitung_otomatis_dari_halaman(): void
    {
        $this->assertSame(0.0, $this->recap->pagesToJuz(0));
        $this->assertSame(0.5, $this->recap->pagesToJuz(10));
        $this->assertSame(1.0, $this->recap->pagesToJuz(20));
        // Juz 1 + Juz 2 penuh = 40 halaman.
        $this->assertSame(2.0, $this->recap->pagesToJuz(40));
        // Juz 1–29 (29 × 20 = 580) + 12 dari 24 halaman Juz 30 = 29,5.
        $this->assertSame(29.5, $this->recap->pagesToJuz(580 + 12));
        $this->assertSame(30.0, $this->recap->pagesToJuz(604));
    }

    public function test_pekan_memakai_isian_guru_dan_jatuh_ke_tanggal_bila_kosong(): void
    {
        $denganPekan = $this->setoran('2026-08-20', ['week_number' => 2]);
        $this->assertSame('2026-08-2', $this->recap->weekKey($denganPekan));

        // 20 Agustus 2026 jatuh pada pekan ke-4 bila dihitung dari tanggal.
        $tanpaPekan = $this->setoran('2026-08-20', []);
        $this->assertSame('2026-08-4', $this->recap->weekKey($tanpaPekan));
    }

    public function test_npt_sts_hanya_sampai_september_dan_sas_sampai_november(): void
    {
        TahfidzStudentTarget::create([
            'student_id' => $this->studentId,
            'tahfidz_group_id' => $this->group->id,
            'academic_year_id' => $this->year->id,
            'semester' => 'ganjil',
            'target_bulan' => 1,
            'target_halaman' => 120,
            'assigned_by' => $this->group->teacher_id,
        ]);

        // Juli–September: 60 baris = 4 halaman. Oktober: 30 baris = 2 halaman.
        $this->setoran('2026-08-05', ['jumlah_baris' => 60]);
        $this->setoran('2026-10-06', ['jumlah_baris' => 30]);

        $rekap = $this->recap->recap(
            $this->book,
            $this->year,
            'ganjil',
            [$this->studentId],
            [$this->studentId => ['name' => 'Santri Leger', 'nis' => '1', 'class' => '7A']],
            [],
            ['npt' => 25, 'ziyadah' => 10, 'rabt' => 10, 'tikrar' => 10, 'sts' => 20, 'sas' => 25],
            null,
        );

        $row = $rekap['rows'][$this->studentId];

        $this->assertSame(120.0, $row['target']['pages']);
        // STS: 4/120 × 100 = 3.33 · SAS: 6/120 × 100 = 5.00
        $this->assertSame(3.33, $row['sts']['npt']);
        $this->assertSame(5.0, $row['sas']['npt']);
        $this->assertSame(4.0, $row['sts']['pages']);
        $this->assertSame(6.0, $row['sas']['pages']);
    }

    public function test_nilai_pekan_dan_rata_rata_bulanan_dari_setoran(): void
    {
        $this->setoran('2026-08-03', ['setoran_type' => 'ziyadah', 'hasil_hafalan' => 90, 'nilai_tikrar' => 80, 'week_number' => 1]);
        $this->setoran('2026-08-10', ['setoran_type' => 'ziyadah', 'hasil_hafalan' => 80, 'nilai_tikrar' => 70, 'week_number' => 2]);
        $this->setoran('2026-08-17', ['setoran_type' => 'robet', 'nilai_setoran' => 85, 'nilai_tikrar' => 75, 'week_number' => 3]);

        $rekap = $this->recap->recap(
            $this->book,
            $this->year,
            'ganjil',
            [$this->studentId],
            [$this->studentId => ['name' => 'Santri Leger']],
            [],
            ['npt' => 25, 'ziyadah' => 10, 'rabt' => 10, 'tikrar' => 10, 'sts' => 20, 'sas' => 25],
            null,
        );

        $row = $rekap['rows'][$this->studentId];

        $this->assertSame(90.0, $row['weeks']['2026-08-1']['ziyadah']);
        $this->assertSame(80.0, $row['weeks']['2026-08-2']['ziyadah']);
        $this->assertSame(85.0, $row['weeks']['2026-08-3']['rabt']);
        $this->assertSame(75.0, $row['weeks']['2026-08-3']['tikrar']);

        // NRr Agustus: ziyadah (90+80)/2 = 85 · rabt 85 · tikrar (80+70+75)/3 = 75.
        $this->assertSame(85.0, $row['nrr']['2026-08']['ziyadah']);
        $this->assertSame(85.0, $row['nrr']['2026-08']['rabt']);
        $this->assertSame(75.0, $row['nrr']['2026-08']['tikrar']);

        // Rapor SAS memakai bobot: NPT kosong (tanpa target) → sisa komponen.
        $this->assertNotNull($row['sas']['rapor']);
        $this->assertNull($row['sts']['nilai']);
    }

    public function test_pekan_hanya_muncul_bila_ada_setoran(): void
    {
        $this->setoran('2026-08-10', ['week_number' => 2, 'jumlah_baris' => 15]);

        $weeks = $this->recap->weeks($this->year, 'ganjil', [$this->studentId]);

        $this->assertSame(['2026-08-2'], array_column($weeks, 'key'));
    }

    /**
     * Hafalan tahfidz berlanjut sampai santri lulus: capaian semester genap
     * ditambahkan ke halaman yang sudah lulus pada semester ganjil.
     */
    public function test_capaian_semester_sebelumnya_dibawa_ke_semester_berikutnya(): void
    {
        // Semester genap tahun ajaran yang SAMA (satu baris per semester).
        $genap = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'genap', 'is_active' => false,
            'start_date' => '2027-01-04', 'end_date' => '2027-06-25',
        ]);

        // Ganjil: 300 baris = 20 halaman. Genap: 150 baris = 10 halaman.
        $this->setoran('2026-09-07', ['jumlah_baris' => 300, 'academic_year_id' => $genap->id]);
        $this->setoran('2027-02-08', ['jumlah_baris' => 150, 'academic_year_id' => $genap->id]);

        $rekap = $this->recap->recapFor(
            $genap,
            'genap',
            [$this->studentId],
            [$this->studentId => ['name' => 'Santri Leger']],
            [],
            ['npt' => 25, 'ziyadah' => 10, 'rabt' => 10, 'tikrar' => 10, 'sts' => 20, 'sas' => 25],
            null,
        );

        $row = $rekap['rows'][$this->studentId];

        $this->assertSame(20.0, $row['carried']['pages']);
        // Capaian = 20 (dibawa) + 10 (semester ini) = 30 halaman.
        $this->assertSame(30.0, $row['sas']['pages']);
        $this->assertSame(30.0, $row['sts']['pages']);
    }

    public function test_target_semester_sebelumnya_ikut_dibawa_untuk_npt(): void
    {
        // Semester genap tahun ajaran yang SAMA (satu baris per semester).
        $genap = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'genap', 'is_active' => false,
            'start_date' => '2027-01-04', 'end_date' => '2027-06-25',
        ]);

        // Target semester ganjil (Juli–Desember) dan target semester genap.
        foreach (['ganjil' => [$this->year->id, 60], 'genap' => [$genap->id, 60]] as $semester => [$yearId, $halaman]) {
            TahfidzStudentTarget::create([
                'student_id' => $this->studentId,
                'tahfidz_group_id' => $this->group->id,
                'academic_year_id' => $yearId,
                'semester' => $semester,
                'target_bulan' => 1,
                'target_halaman' => $halaman,
                'assigned_by' => $this->group->teacher_id,
            ]);
        }

        $this->setoran('2026-09-07', ['jumlah_baris' => 600, 'academic_year_id' => $genap->id]); // 40 halaman
        $this->setoran('2027-02-08', ['jumlah_baris' => 300, 'academic_year_id' => $genap->id]); // 20

        $rekap = $this->recap->recapFor(
            $genap,
            'genap',
            [$this->studentId],
            [$this->studentId => ['name' => 'Santri Leger']],
            [],
            ['npt' => 25, 'ziyadah' => 10, 'rabt' => 10, 'tikrar' => 10, 'sts' => 20, 'sas' => 25],
            null,
        );

        $row = $rekap['rows'][$this->studentId];

        // Target kumulatif 60 + 60 = 120 halaman; capaian 40 + 20 = 60 halaman.
        $this->assertSame(60.0, $row['carried']['target_pages']);
        $this->assertSame(60.0, $row['sas']['pages']);
        $this->assertSame(50.0, $row['sas']['npt']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function setoran(string $date, array $attributes): TahfidzSetoran
    {
        return TahfidzSetoran::create(array_merge([
            'student_id' => $this->studentId,
            'teacher_id' => $this->group->teacher_id,
            'tahfidz_group_id' => $this->group->id,
            'academic_year_id' => $this->year->id,
            'setoran_date' => $date,
            'setoran_type' => 'ziyadah',
            'status' => 'lulus',
        ], $attributes));
    }
}
