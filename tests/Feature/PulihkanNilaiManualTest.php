<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\NilaiSumatif;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Services\SumatifHarianService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PulihkanNilaiManualTest extends TestCase
{
    use RefreshDatabase;

    private TeacherAdminBook $book;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Uji Pulih', 'code' => 'UUP',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77777777',
            'name' => 'Sekolah Uji Pulih',
        ]);

        $ay = AcademicYear::create([
            'name' => '2025/2026',
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $gradeLevelId = (string) Str::uuid();
        DB::table('grade_levels')->insert([
            'id' => $gradeLevelId, 'school_id' => $school->id, 'level' => 9, 'name' => 'Kelas 9',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $group = StudyGroup::create([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'grade_level_id' => $gradeLevelId,
            'name' => '9B', 'code' => '9B', 'is_active' => true,
        ]);

        $subject = Subject::create([
            'school_id' => $school->id,
            'code' => 'QLG',
            'name' => 'Qowaid Lughoh',
            'credit_hours' => 2,
            'is_active' => true,
        ]);

        $role = Role::create(['name' => 'Satuan Pendidikan', 'guard_name' => 'web', 'level' => 3]);

        $teacher = User::create([
            'name' => 'Guru Pulih',
            'email' => 'guru.pulih@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $teacher->assignRole($role);

        $this->student = Student::create([
            'school_id' => $school->id,
            'nisn' => '1234567890',
            'name' => 'FARRISAH AINUN NAFIAH',
            'gender' => 'P',
        ]);

        $this->book = TeacherAdminBook::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'study_group_id' => $group->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'semester' => 'ganjil',
            'is_active' => true,
        ]);
    }

    private function isiNilaiAwal(): NilaiSumatif
    {
        // RS 89,19 → dibulatkan 89 (SH 75 & 99 + S6 93,58), STS 75, SAS 80.
        app(SumatifHarianService::class)->upsertSumatif($this->book, $this->student->id, [
            'sh' => ['s1' => 75, 's2' => 99, 's6' => 93.58],
            'sts_murni' => 52,
            'sts' => 75,
            'sas_murni' => 52,
            'sas' => 80,
        ]);

        return NilaiSumatif::where('admin_book_id', $this->book->id)
            ->where('student_id', $this->student->id)
            ->firstOrFail();
    }

    public function test_kunci_manual_sisa_angka_otomatis_dilepas_dan_dihitung_ulang(): void
    {
        $row = $this->isiNilaiAwal();

        // Kondisi lama: NR Final & NR Murni terkunci manual padahal angkanya
        // sama dengan hasil rumus — sisa kiriman balik halaman.
        $row->forceFill([
            'nr_murni_manual' => true,
            'nr_final_manual' => true,
            'nr_murni' => 83.25,
            'nr_final' => 83.25,
        ])->save();

        // Dry-run tidak boleh menulis apa pun.
        $this->artisan('nilai:pulihkan-manual', ['--book' => $this->book->id])
            ->assertSuccessful();

        $this->assertTrue((bool) $row->fresh()->nr_final_manual);

        // --apply melepas kunci dan menghitung ulang dari nilai asli.
        $this->artisan('nilai:pulihkan-manual', ['--book' => $this->book->id, '--apply' => true])
            ->assertSuccessful();


        $row->refresh();
        $this->assertFalse((bool) $row->nr_final_manual);
        $this->assertFalse((bool) $row->nr_murni_manual);
        // RS 89,19 dibulatkan 89; RSA (75+80)/2 = 77,5 → NR Murni 83,25.
        $this->assertSame(83.25, (float) $row->nr_murni);
        // Rumus berbobot = 80,38. Lantai NR Murni dinonaktifkan (2026-12-12),
        // jadi 80,38 dipakai apa adanya lalu dibulatkan ke terdekat menjadi 80.
        $this->assertSame(80.0, (float) $row->nr_final);
    }

    public function test_koreksi_guru_yang_berbeda_dari_rumus_tidak_dilepas(): void
    {
        $row = $this->isiNilaiAwal();

        $row->forceFill([
            'nr_final_manual' => true,
            'nr_final' => 85,
        ])->save();

        $this->artisan('nilai:pulihkan-manual', ['--book' => $this->book->id, '--apply' => true])
            ->assertSuccessful();

        $row->refresh();
        $this->assertTrue((bool) $row->nr_final_manual, 'Koreksi guru yang sengaja beda harus dipertahankan.');
        $this->assertSame(85.0, (float) $row->nr_final);
    }
}
