<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\NilaiSumatif;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Services\Arsip\RaporPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Format angka pada rapor cetak: nol desimal yang tidak perlu dibuang
 * (98,0 → 98) dan pemisah desimal memakai titik, bukan koma.
 */
class RaporFormatAngkaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private Student $student;

    private Subject $subject;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Angka', 'code' => 'UAN',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '11223344',
            'name' => 'Sekolah Angka',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7,
            'name' => 'Kelas VII', 'fase' => 'D', 'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $grade->id,
            'name' => '7A', 'code' => '7A-ANG', 'capacity' => 30, 'is_active' => true,
        ]);

        $this->student = Student::create([
            'id' => (string) Str::uuid(),
            'school_id' => $this->school->id,
            'nisn' => '9988000011',
            'nis' => 'ANG-01',
            'name' => 'Siti Aminah',
            'gender' => 'P',
            'status' => 'active',
        ]);

        // Santri harus punya riwayat kelas agar rapor mencetak tabel nilai.
        StudentClassHistory::create([
            'student_id' => $this->student->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'is_active' => true,
            'join_date' => '2026-07-01',
            'attendance_number' => 1,
        ]);

        $this->guru = User::create([
            'name' => 'Guru Angka',
            'email' => 'guru.angka@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->subject = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MTK', 'name' => 'Matematika',
            'credit_hours' => 2, 'is_active' => true,
        ]);

        $book = TeacherAdminBook::create([
            'teacher_id' => $this->guru->id, 'subject_id' => $this->subject->id,
            'study_group_id' => $this->group->id, 'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        GradeLevelSubject::create([
            'grade_level_id' => $this->group->grade_level_id, 'subject_id' => $this->subject->id,
            'academic_year_id' => $this->ay->id, 'allocation_hours' => 2,
            'sort_order' => 1, 'is_active' => true,
        ]);

        // Nilai 98,5 dan 98,0 supaya kedua kasus desimal muncul di tabel.
        NilaiSumatif::create([
            'admin_book_id' => $book->id, 'student_id' => $this->student->id,
            'academic_year_id' => $this->ay->id, 'semester' => 'ganjil', 'sts' => 98.5,
        ]);
    }

    /**
     * Render HTML rapor dan ambil isi sel angka (nilai, KKTP, jumlah).
     *
     * @return array<int, string>
     */
    private function renderNumberCells(string $bahasa): array
    {
        $html = app(RaporPdfService::class)->renderHtml(
            $this->school->id,
            $this->group,
            $this->ay,
            $this->ay->id,
            'ganjil',
            'sts',
            $this->student,
            $bahasa,
        );

        preg_match_all('/<td class="(?:nilai-col|kkm|jumlah-col)">(.*?)<\/td>/s', $html, $m);

        return array_map('trim', $m[1]);
    }

    public function test_rapor_indonesia_membulatkan_nilai_dan_tetap_memakai_titik(): void
    {
        $cells = $this->renderNumberCells('id');

        $this->assertNotEmpty($cells, 'Tabel nilai rapor Indonesia tidak tercetak.');
        // Nilai dibulatkan sesuai pengaturan sekolah (default: nilai terdekat),
        // jadi 98,5 → 99 di rapor — sama dengan angka di leger.
        $this->assertContains('99', $cells);
        $this->assertNotContains('98,5', $cells);

        foreach ($cells as $cell) {
            $this->assertStringNotContainsString(',', $cell);
        }
    }

    public function test_angka_arab_dibulatkan_dan_memakai_titik_tengah_untuk_desimal(): void
    {
        $cells = $this->renderNumberCells('ar');

        $this->assertNotEmpty($cells, 'Tabel nilai rapor Arab tidak tercetak.');
        $this->assertContains('٩٩', $cells);

        foreach ($cells as $cell) {
            $this->assertStringNotContainsString(',', $cell);
            $this->assertStringNotContainsString('٫', $cell);
            $this->assertStringNotContainsString('.', $cell);
        }
    }

    public function test_formatter_membuang_nol_desimal_dan_memakai_titik(): void
    {
        // Closure $num diuji langsung dari file Blade agar logika cetak yang
        // sama (bukan salinan) yang diverifikasi.
        $source = file_get_contents(resource_path('views/nilai-kelas/rapor-cetak.blade.php'));
        preg_match('/\$num = function \(\$value\) use \(\$isArabic\) \{.*?\n    \};/s', $source, $m);
        $this->assertNotEmpty($m, 'Formatter $num tidak ditemukan di rapor-cetak.blade.php');

        foreach (['id', 'ar'] as $bahasa) {
            $isArabic = $bahasa === 'ar';
            $num = eval('return '.$m[0].';');

            $this->assertSame($isArabic ? '٩٨' : '98', $num('98.0'), "Bahasa {$bahasa}: 98.0");
            $this->assertSame($isArabic ? '٩٨' : '98', $num('98,0'), "Bahasa {$bahasa}: 98,0");
            $this->assertSame($isArabic ? '٩٨·٥' : '98.5', $num('98.5'), "Bahasa {$bahasa}: 98.5");
            $this->assertSame($isArabic ? '٩٨·٥' : '98.5', $num('98,5'), "Bahasa {$bahasa}: 98,5");
            $this->assertSame($isArabic ? '١٠٠' : '100', $num(100), "Bahasa {$bahasa}: 100");
            $this->assertSame($isArabic ? '١٠٠' : '100', $num('100.0'), "Bahasa {$bahasa}: 100.0");
        }
    }
}
