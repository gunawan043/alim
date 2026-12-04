<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\InstitutionDecree;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Payload matriks yang rusak (JSON tak terbaca) tidak boleh diperlakukan
 * sebagai "kosongkan SK". Sebelum perbaikan, `json_decode` yang null
 * diubah menjadi [] lalu dikirim ke saveMatrix, sehingga satu kiriman rusak
 * menghapus seluruh penugasan tanpa peringatan.
 */
class PayloadMatriksRusakTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId, 'name' => 'Unit Payload', 'code' => 'UPL',
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId, 'npsn' => '12345077',
            'name' => 'Sekolah Payload', 'school_level' => 'sma', 'is_active' => true,
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);

        GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 10, 'name' => 'Kelas 10', 'code' => '10',
        ]);

        $this->user = User::create([
            'name' => 'Admin Payload', 'email' => 'admin.payload@test.local',
            'password' => bcrypt('password'), 'is_active' => true, 'is_system_admin' => true,
        ]);
    }

    private function buatSkDenganPenugasan(): InstitutionDecree
    {
        $decree = InstitutionDecree::create([
            'decree_number' => 'SK-'.Str::random(6),
            'decree_type' => 'SK Pembagian Tugas',
            'title' => 'Pembagian Tugas Mengajar',
            'academic_year_id' => $this->year->id,
            'school_id' => $this->school->id,
            'issued_date' => '2026-07-01',
            'effective_date' => '2026-07-01',
            'status' => 'draft',
        ]);

        $grade = GradeLevel::where('school_id', $this->school->id)->first();

        $group = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id, 'name' => '10A', 'code' => '10A', 'is_active' => true,
        ]);

        $subject = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true,
        ]);

        $guru = [];
        foreach (range(1, 3) as $i) {
            $guru[$i] = User::create([
                'name' => 'Guru '.$i, 'email' => 'guru'.$i.'.payload@test.local',
                'password' => bcrypt('password'), 'is_active' => true,
            ]);
        }

        foreach ($guru as $i => $teacher) {
            TeachingAssignment::create([
                'decree_id' => $decree->id,
                'teacher_id' => $teacher->id,
                'school_id' => $this->school->id,
                'academic_year_id' => $this->year->id,
                'study_group_id' => $group->id,
                'subject_id' => $subject->id,
                'role' => 'guru_mapel',
                'weekly_hours' => 2,
                'status' => 'active',
            ]);
        }

        return $decree;
    }

    public function test_json_rusak_tidak_menghapus_penugasan(): void
    {
        $decree = $this->buatSkDenganPenugasan();

        $response = $this->actingAs($this->user)->put(
            route('user.institution-decrees.update', ['userId' => $this->user->id, 'id' => $decree->id]),
            [
                'title' => 'Pembagian Tugas Mengajar',
                'academic_year_id' => $this->year->id,
                'school_id' => $this->school->id,
                'issued_date' => '2026-07-01',
                'effective_date' => '2026-07-01',
                'assignments_json' => '{rusak-bukan-json',
                'other_tasks_json' => '[]',
            ]
        );

        $this->assertTrue($response->isRedirect(), 'Permintaan harus dikembalikan, bukan diterima.');

        $this->assertSame(
            3,
            TeachingAssignment::where('decree_id', $decree->id)->where('status', 'active')->count(),
            'Penugasan tidak boleh hilang saat payload rusak.'
        );
    }

    public function test_json_tidak_dikirim_tidak_menghapus_penugasan(): void
    {
        $decree = $this->buatSkDenganPenugasan();

        $this->actingAs($this->user)->put(
            route('user.institution-decrees.update', ['userId' => $this->user->id, 'id' => $decree->id]),
            [
                'title' => 'Pembagian Tugas Mengajar',
                'academic_year_id' => $this->year->id,
                'school_id' => $this->school->id,
                'issued_date' => '2026-07-01',
                'effective_date' => '2026-07-01',
            ]
        );

        $this->assertSame(
            3,
            TeachingAssignment::where('decree_id', $decree->id)->where('status', 'active')->count(),
            'Penugasan tetap utuh saat editor tidak mengirim matriks.'
        );
    }
}
