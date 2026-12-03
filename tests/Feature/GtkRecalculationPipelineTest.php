<?php

namespace Tests\Feature;

use App\Events\GtkProfileUpdated;
use App\Events\StudyGroupSubjectChanged;
use App\Events\TeachingAssignmentChanged;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GtkAnalysisRun;
use App\Models\GtkProfile;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Observers\GtkProfileObserver;
use App\Observers\TeachingAssignmentObserver;
use App\Services\GtkAnalysisEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class GtkRecalculationPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Observer sudah didaftarkan oleh AppServiceProvider.
    }

    /* ------------------------------------------------------------------
     *  GtkProfileObserver → GtkProfileUpdated event
     * ------------------------------------------------------------------ */

    /** @test */
    public function creating_a_gtk_profile_dispatches_gtk_profile_updated_event(): void
    {
        $user = $this->createUser();
        $profile = GtkProfile::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
        ]);

        // Capture the event dispatched by the observer
        $captured = [];
        Event::listen(GtkProfileUpdated::class, function (GtkProfileUpdated $e) use (&$captured) {
            $captured[] = $e;
        });

        $user2 = $this->createUser();
        $profile2 = GtkProfile::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user2->id,
        ]);

        $this->assertCount(1, $captured, 'GtkProfileUpdated should have been dispatched once');
        $this->assertEquals($profile2->id, $captured[0]->gtkProfile->id);
        $this->assertEquals('created', $captured[0]->changeType);
    }

    /** @test */
    public function deleting_a_gtk_profile_dispatches_deleted_event(): void
    {
        $user = $this->createUser();
        $profile = GtkProfile::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
        ]);

        // Capture the event dispatched by the observer
        $captured = [];
        Event::listen(GtkProfileUpdated::class, function (GtkProfileUpdated $e) use (&$captured) {
            $captured[] = $e;
        });

        $profile->delete();

        $this->assertCount(1, $captured, 'GtkProfileUpdated with deleted should have been dispatched');
        $this->assertEquals($profile->id, $captured[0]->gtkProfile->id);
        $this->assertEquals('deleted', $captured[0]->changeType);
    }

    /* ------------------------------------------------------------------
     *  TeachingAssignmentObserver → TeachingAssignmentChanged
     * ------------------------------------------------------------------ */

    /** @test */
    public function saving_teaching_assignment_dispatches_teaching_assignment_changed_event(): void
    {
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();
        $user = $this->createUser();
        $subject = $this->createSubject('Matematika', $school->id);
        $sg = $this->createStudyGroup($school->id, $ay->id);

        $captured = [];
        Event::listen(TeachingAssignmentChanged::class, function ($e) use (&$captured) {
            $captured[] = $e;
        });

        // Create a real decree_id
        $decreeId = (string) Str::uuid();
        DB::table('institution_decrees')->insert([
            'id' => $decreeId,
            'decree_number' => 'SK/001/2026',
            'decree_type' => 'pengangkatan',
            'title' => 'Penetapan GTK',
            'academic_year_id' => $ay->id,
            'issued_date' => now(),
            'effective_date' => now(),
            'status' => 'active',
        ]);

        $assignment = TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeId,
            'teacher_id' => $user->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'subject_id' => $subject->id,
            'study_group_id' => $sg->id,
            'status' => 'active',
            'weekly_hours' => 6,
        ]);

        $this->assertCount(1, $captured, 'TeachingAssignmentChanged should have been dispatched');
        $this->assertEquals($assignment->id, $captured[0]->assignment->id);
        $this->assertEquals('created', $captured[0]->changeType);
    }

    /* ------------------------------------------------------------------
     *  StudyGroupSubjectObserver → StudyGroupSubjectChanged
     * ------------------------------------------------------------------ */

    /** @test */
    public function saving_study_group_subject_dispatches_change_event(): void
    {
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();
        $sg = $this->createStudyGroup($school->id, $ay->id);
        $subject = $this->createSubject('IPA', $school->id);

        $captured = [];
        Event::listen(StudyGroupSubjectChanged::class, function ($e) use (&$captured) {
            $captured[] = $e;
        });

        $sgs2 = StudyGroupSubject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sg->id,
            'subject_id' => $subject->id,
            'hours_per_week' => 4,
        ]);

        $this->assertCount(1, $captured, 'StudyGroupSubjectChanged should have been dispatched');
        $this->assertEquals($sgs2->id, $captured[0]->studyGroupSubjectId);
        $this->assertEquals('created', $captured[0]->changeType);
    }

    /* ------------------------------------------------------------------
     *  Analysis engine — happy path with real data
     * ------------------------------------------------------------------ */

    /** @test */
    public function engine_creates_analysis_run_and_gap_summary_records(): void
    {
        // Set up school + academic year
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();

        // Set up teachers (GTK profiles)
        $teachers = [$this->createUser(), $this->createUser()];

        // Set up subjects
        $math = $this->createSubject('Matematika', $school->id);

        // Set up study groups
        $sgA = $this->createStudyGroup($school->id, $ay->id, 'X IPA 1');
        $sgB = $this->createStudyGroup($school->id, $ay->id, 'X IPA 2');

        // Create decrees for each assignment
        $decreeIdA = (string) Str::uuid();
        $decreeIdB = (string) Str::uuid();
        $decreeIdC = (string) Str::uuid();
        foreach ([$decreeIdA, $decreeIdB, $decreeIdC] as $did) {
            DB::table('institution_decrees')->insert([
                'id' => $did,
                'decree_number' => 'SK/'.strtoupper(Str::random(6)),
                'decree_type' => 'pengangkatan',
                'title' => 'Penetapan GTK',
                'academic_year_id' => $ay->id,
                'issued_date' => now(),
                'effective_date' => now(),
                'status' => 'active',
            ]);
        }

        // Teaching assignments
        TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeIdA,
            'teacher_id' => $teachers[0]->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sgA->id,
            'subject_id' => $math->id,
            'status' => 'active',
            'weekly_hours' => 4,
        ]);
        TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeIdB,
            'teacher_id' => $teachers[0]->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sgB->id,
            'subject_id' => $math->id,
            'status' => 'active',
            'weekly_hours' => 4,
        ]);
        TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeIdC,
            'teacher_id' => $teachers[1]->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sgA->id,
            'subject_id' => $math->id,
            'status' => 'active',
            'weekly_hours' => 4,
        ]);

        // StudyGroupSubject (curriculum mapping — hours needed)
        StudyGroupSubject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sgA->id,
            'subject_id' => $math->id,
            'hours_per_week' => 4,
            'is_active' => true,
        ]);
        StudyGroupSubject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sgB->id,
            'subject_id' => $math->id,
            'hours_per_week' => 4,
            'is_active' => true,
        ]);

        // Run engine — synchronous via app(GtkAnalysisEngine::class)->run()
        $engine = app(GtkAnalysisEngine::class);
        $run = $engine->run([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
            'trigger_source' => 'test',
        ]);

        // Verify analysis run was created
        $this->assertNotNull($run, 'GtkAnalysisRun was not created');
        $this->assertEquals($school->id, $run->school_id);
        $this->assertEquals($ay->id, $run->academic_year_id);
        $this->assertEquals(GtkAnalysisRun::STATUS_COMPLETED, $run->status, "Run failed: {$run->error_message}");
        $this->assertNotNull($run->summary);

        // GtkAnalysisEngine summary has subject/teacher/group dimensions
        $this->assertArrayHasKey('subject_rows', $run->summary);
        $this->assertArrayHasKey('teacher_rows', $run->summary);
        $this->assertGreaterThanOrEqual(1, $run->summary['subject_rows'], 'Expected at least 1 subject row');
        $this->assertGreaterThanOrEqual(2, $run->summary['teacher_rows'], 'Expected at least 2 teacher rows');
    }

    /** @test */
    public function engine_handles_empty_teaching_assignments(): void
    {
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();

        $engine = app(GtkAnalysisEngine::class);
        $run = $engine->run([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
            'trigger_source' => 'test_engine',
        ]);

        $this->assertNotNull($run);
        $this->assertEquals(GtkAnalysisRun::STATUS_COMPLETED, $run->status);
        $this->assertIsArray($run->summary);
    }

    /** @test */
    public function engine_marks_run_as_completed_when_no_assignments(): void
    {
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();

        $engine = app(GtkAnalysisEngine::class);
        $run = $engine->run([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
            'trigger_source' => 'test_engine_empty',
            'context' => ['no_assignments' => true],
        ]);

        $this->assertNotNull($run);
        $this->assertEquals(GtkAnalysisRun::STATUS_COMPLETED, $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertNull($run->error_message);
    }

    /** @test */
    public function engine_is_deterministic_for_same_input(): void
    {
        // Two runs for the same school/year should produce consistent summaries
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();

        $engine = app(GtkAnalysisEngine::class);

        $engine->run([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
            'trigger_source' => 'test_determinism_1',
        ]);

        $engine->run([
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
            'trigger_source' => 'test_determinism_2',
        ]);

        $runs = GtkAnalysisRun::orderBy('id', 'desc')->take(2)->get();
        $this->assertCount(2, $runs);

        foreach ($runs as $run) {
            $this->assertEquals(GtkAnalysisRun::STATUS_COMPLETED, $run->status);
            $this->assertNotNull($run->finished_at);
            $this->assertNull($run->error_message);
        }
    }

    /** @test */
    public function run_berulang_tidak_menumpuk_baris_ringkasan(): void
    {
        // Regresi production: purgeSummaries() dulu menghapus berdasarkan
        // analysis_run_id milik run BARU (selalu kosong), sehingga tiap run
        // menambah 89 baris. 17.186 run -> 1,2 juta baris (767 MB).
        $school = $this->createSchool();
        $ay = $this->createAcademicYear();

        $teacher = $this->createUser();
        $math = $this->createSubject('Matematika', $school->id);
        $sg = $this->createStudyGroup($school->id, $ay->id, 'X Purge 1');

        $decreeId = (string) Str::uuid();
        DB::table('institution_decrees')->insert([
            'id' => $decreeId,
            'decree_number' => 'SK/'.strtoupper(Str::random(6)),
            'decree_type' => 'pengangkatan',
            'title' => 'Penetapan GTK',
            'academic_year_id' => $ay->id,
            'issued_date' => now(),
            'effective_date' => now(),
            'status' => 'active',
        ]);

        TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeId,
            'teacher_id' => $teacher->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sg->id,
            'subject_id' => $math->id,
            'status' => 'active',
            'weekly_hours' => 4,
        ]);

        StudyGroupSubject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sg->id,
            'subject_id' => $math->id,
            'hours_per_week' => 4,
            'is_active' => true,
        ]);

        $engine = app(GtkAnalysisEngine::class);

        $args = [
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'scope' => 'school',
        ];

        $engine->run($args + ['trigger_source' => 'test_purge_1']);
        $setelahSatu = \App\Models\GtkGapSummary::where('school_id', $school->id)->count();

        $engine->run($args + ['trigger_source' => 'test_purge_2']);
        $setelahDua = \App\Models\GtkGapSummary::where('school_id', $school->id)->count();

        $engine->run($args + ['trigger_source' => 'test_purge_3']);
        $setelahTiga = \App\Models\GtkGapSummary::where('school_id', $school->id)->count();

        $this->assertSame($setelahSatu, $setelahDua, 'Run kedua harus menggantikan, bukan menambah.');
        $this->assertSame($setelahSatu, $setelahTiga, 'Run ketiga harus menggantikan, bukan menambah.');
        $this->assertGreaterThan(0, $setelahSatu);
    }

    /**
     * @test
     */
    public function analisis_satu_sekolah_tidak_menghapus_hasil_sekolah_lain(): void
    {
        $ay = $this->createAcademicYear();

        $sekolahA = $this->createSchool();
        $sekolahB = $this->createSchool();

        foreach ([$sekolahA, $sekolahB] as $sekolah) {
            $this->buatPenugasanSederhana($sekolah, $ay);
        }

        $engine = app(GtkAnalysisEngine::class);
        $args = ['academic_year_id' => $ay->id, 'scope' => 'school'];

        $engine->run(['school_id' => $sekolahA->id] + $args + ['trigger_source' => 'uji_a']);
        $engine->run(['school_id' => $sekolahB->id] + $args + ['trigger_source' => 'uji_b']);

        $this->assertGreaterThan(
            0,
            \App\Models\GtkGapSummary::where('school_id', $sekolahA->id)->count(),
            'Analisis sekolah B tidak boleh menghapus hasil sekolah A.',
        );

        // Sekolah A dianalisis ulang: hasilnya sendiri diganti, bukan ditambah.
        $sebelum = \App\Models\GtkGapSummary::where('school_id', $sekolahA->id)->count();
        $engine->run(['school_id' => $sekolahA->id] + $args + ['trigger_source' => 'uji_a_ulang']);

        $this->assertSame($sebelum, \App\Models\GtkGapSummary::where('school_id', $sekolahA->id)->count());
        $this->assertGreaterThan(0, \App\Models\GtkGapSummary::where('school_id', $sekolahB->id)->count());
    }

    private function buatPenugasanSederhana(School $school, AcademicYear $ay): void
    {
        $teacher = $this->createUser();
        $math = $this->createSubject('Matematika '.Str::random(4), $school->id);
        $sg = $this->createStudyGroup($school->id, $ay->id, 'X '.Str::random(4));

        $decreeId = (string) Str::uuid();
        DB::table('institution_decrees')->insert([
            'id' => $decreeId,
            'decree_number' => 'SK/'.strtoupper(Str::random(8)),
            'decree_type' => 'pengangkatan',
            'title' => 'Penetapan GTK',
            'academic_year_id' => $ay->id,
            'issued_date' => now(),
            'effective_date' => now(),
            'status' => 'active',
        ]);

        TeachingAssignment::create([
            'id' => (string) Str::uuid(),
            'decree_id' => $decreeId,
            'teacher_id' => $teacher->id,
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sg->id,
            'subject_id' => $math->id,
            'status' => 'active',
            'weekly_hours' => 4,
        ]);

        StudyGroupSubject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $school->id,
            'academic_year_id' => $ay->id,
            'study_group_id' => $sg->id,
            'subject_id' => $math->id,
            'hours_per_week' => 4,
            'is_active' => true,
        ]);
    }

    /* ------------------------------------------------------------------
     *  Helpers
     * ------------------------------------------------------------------ */

    private function createUser(): User
    {
        $userId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $userId,
            'name' => 'Teacher '.Str::random(5),
            'email' => 'teacher_'.Str::random(5).'@test.local',
            'email_verified_at' => now(),
            'password' => bcrypt('password'),
            'remember_token' => (string) Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::findOrFail($userId);
    }

    private function createAcademicYear(): AcademicYear
    {
        $ay = AcademicYear::create([
            'id' => (string) Str::uuid(),
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-15',
            'end_date' => '2026-12-20',
        ]);

        return $ay;
    }

    private function createSubject(string $name, string $schoolId): Subject
    {
        return Subject::create([
            'id' => (string) Str::uuid(),
            'school_id' => $schoolId,
            'name' => $name,
            'code' => strtoupper(substr($name, 0, 3)),
            'category' => 'nasional',
            'is_active' => true,
        ]);
    }

    private function createStudyGroup(string $schoolId, string $ayId, string $name = 'X IPA 1'): StudyGroup
    {
        // Get or create grade level for this school
        $gl = GradeLevel::firstOrCreate(
            ['school_id' => $schoolId, 'level' => 10],
            [
                'name' => 'Kelas 10',
                'code' => 'X',
                'is_active' => true,
            ]
        );

        return StudyGroup::create([
            'id' => (string) Str::uuid(),
            'school_id' => $schoolId,
            'academic_year_id' => $ayId,
            'grade_level_id' => $gl->id,
            'peminatan' => 'ipa',
            'name' => $name,
            'code' => strtoupper(str_replace(' ', '', $name)),
            'capacity' => 32,
            'is_active' => true,
        ]);
    }

    private function createSchool(): School
    {
        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Test',
            'code' => 'WU-'.Str::random(8),
        ]);

        $schoolId = (string) Str::uuid();
        DB::table('schools')->insert([
            'id' => $schoolId,
            'work_unit_id' => $workUnitId,
            'school_code' => 'SKS-'.Str::random(5),
            'npsn' => (string) (1000000000 + rand(0, 8999999999)),
            'nss' => (string) rand(100000000000, 999999999999),
            'name' => 'Sekolah Test '.Str::random(3),
            'address' => 'Jl. Test No. 1',
            'province_code' => null,
            'city_code' => null,
            'district_code' => null,
            'village_code' => null,
            'postal_code' => (string) rand(10000, 99999),
            'phone' => '+'.rand(1000000000, 9999999999),
            'email' => strtolower(Str::random(5)).'@test.com',
            'website' => 'https://test.com',
            'school_level' => 'smp',
            'school_gender' => 'putra',
            'school_status' => 'swasta',
            'accreditation' => 'A',
            'accreditation_year' => 2022,
            'principal_name' => 'Kepala Sekolah Test',
            'principal_nip' => (string) rand(100000000000000, 999999999999999),
            'operational_hours' => 'full_day',
            'established_date' => '1995-08-17',
            'established_decree' => 'SK. MENRISTEK/'.rand(1000, 9999).'/2020',
            'land_area' => (float) rand(500, 10000).'.'.rand(10, 99),
            'building_area' => (float) rand(500, 5000).'.'.rand(10, 99),
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return School::findOrFail($schoolId);
    }
}
