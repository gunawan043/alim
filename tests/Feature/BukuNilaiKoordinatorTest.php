<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\GradeLevel;
use App\Models\InstitutionDecree;
use App\Models\OtherTeacherTask;
use App\Models\Role;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\SubjectGroup;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Buku Nilai Saya selalu mengikuti SK guru itu sendiri; buku guru rumpun
 * dipisah ke halaman Buku Nilai Koordinator.
 */
class BukuNilaiKoordinatorTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected AcademicYear $ay;

    protected WorkUnit $unit;

    protected StudyGroup $groupA;

    protected StudyGroup $groupB;

    protected Subject $matematika;

    protected Subject $pai;

    protected User $koordinator;

    protected User $guruAgama;

    protected User $guruLain;

    protected TeacherAdminBook $bookKoordinator;

    protected TeacherAdminBook $bookGuruAgama;

    protected TeacherAdminBook $bookGuruLain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = WorkUnit::create([
            'name' => 'Unit Uji Koordinator', 'code' => 'UUK', 'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $this->unit->id, 'npsn' => '90909999', 'name' => 'Sekolah Uji Koordinator',
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 8, 'name' => 'Kelas 8', 'fase' => 'D', 'is_active' => true,
        ]);

        $this->groupA = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id, 'grade_level_id' => $grade->id,
            'name' => '8A', 'code' => '8A', 'is_active' => true,
        ]);

        $this->groupB = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->ay->id, 'grade_level_id' => $grade->id,
            'name' => '8B', 'code' => '8B', 'is_active' => true,
        ]);

        // Migrasi sudah membuat rumpun bawaan (umum/agama/bahasa/tahfidz).
        $umum = SubjectGroup::firstOrCreate(['code' => 'umum'], [
            'name' => 'Umum', 'coordinator_task_name' => 'Koordinator Guru Umum', 'is_active' => true,
        ]);
        $agama = SubjectGroup::firstOrCreate(['code' => 'agama'], [
            'name' => 'Agama', 'coordinator_task_name' => 'Koordinator Guru Agama', 'is_active' => true,
        ]);

        $this->matematika = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MAT', 'name' => 'Matematika',
            'credit_hours' => 4, 'is_active' => true, 'subject_group_id' => $umum->id,
        ]);
        $fisika = Subject::create([
            'school_id' => $this->school->id, 'code' => 'FIS', 'name' => 'Fisika',
            'credit_hours' => 3, 'is_active' => true, 'subject_group_id' => $umum->id,
        ]);
        $this->pai = Subject::create([
            'school_id' => $this->school->id, 'code' => 'PAI', 'name' => 'Pendidikan Agama Islam',
            'credit_hours' => 3, 'is_active' => true, 'subject_group_id' => $agama->id,
        ]);

        $this->koordinator = $this->buatUser('Koordinator Umum', 'koor@test.local', 'Koordinator Guru Umum');
        $this->guruAgama = $this->buatUser('Guru Agama', 'agama@test.local', 'Guru Agama');
        $this->guruLain = $this->buatUser('Guru Fisika', 'fisika@test.local', 'Guru Mapel');

        // Koordinator rumpun umum: tugas tambahan resmi (per sekolah).
        OtherTeacherTask::create([
            'teacher_id' => $this->koordinator->id,
            'school_id' => $this->school->id,
            'work_unit_id' => $this->unit->id,
            'academic_year_id' => $this->ay->id,
            'task_name' => 'Koordinator Guru Umum',
            'task_code' => 'koordinator-guru-umum',
            'weekly_hours' => 2,
            'is_active' => true,
        ]);

        $decree = InstitutionDecree::create([
            'decree_number' => 'TEST/KOOR/001',
            'decree_type' => 'teaching_assignment',
            'title' => 'SK Uji Koordinator',
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->tugas($decree, $this->koordinator, $this->matematika, $this->groupA);
        $this->tugas($decree, $this->guruLain, $fisika, $this->groupB);
        $this->tugas($decree, $this->guruAgama, $this->pai, $this->groupA);

        $this->bookKoordinator = $this->buku($this->koordinator, $this->matematika, $this->groupA);
        $this->bookGuruLain = $this->buku($this->guruLain, $fisika, $this->groupB);
        $this->bookGuruAgama = $this->buku($this->guruAgama, $this->pai, $this->groupA);
    }

    private function buatUser(string $name, string $email, string $jabatan): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => bcrypt('password'), 'is_active' => true,
        ]);

        GtkEmployment::create([
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'status_kepegawaian' => 'Tetap',
            'jabatan' => $jabatan,
        ]);

        $user->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        return $user;
    }

    private function tugas(InstitutionDecree $decree, User $guru, Subject $subject, StudyGroup $group): void
    {
        TeachingAssignment::create([
            'decree_id' => $decree->id,
            'teacher_id' => $guru->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $group->id,
            'subject_id' => $subject->id,
            'weekly_hours' => 3,
            'status' => 'active',
        ]);
    }

    private function buku(User $guru, Subject $subject, StudyGroup $group): TeacherAdminBook
    {
        // Observer penugasan sudah membuat buku; firstOrCreate menghindari bentrok.
        return TeacherAdminBook::firstOrCreate([
            'teacher_id' => $guru->id,
            'subject_id' => $subject->id,
            'study_group_id' => $group->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
        ], [
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);
    }

    private function url(string $path): string
    {
        return '/'.$this->koordinator->id.'/schools'.$path;
    }

    public function test_buku_nilai_saya_hanya_buku_sendiri_walau_koordinator(): void
    {
        $response = $this->actingAs($this->koordinator)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel'));

        $response->assertOk();

        $ids = TeacherAdminBook::forTeacherWorkspace($this->koordinator->id)
            ->pluck('id')->all();
        $this->assertSame([$this->bookKoordinator->id], $ids);

        // Halaman koordinator tersedia sebagai tab.
        $response->assertSee('Buku Nilai Koordinator');
    }

    public function test_halaman_koordinator_hanya_menampilkan_rumpun_yang_dikoordinasikan(): void
    {
        $response = $this->actingAs($this->koordinator)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel/koordinator'));

        $response->assertOk();
        $response->assertSee('Matematika');
        $response->assertSee('Fisika');
        // Rumpun agama bukan tanggung jawabnya.
        $response->assertDontSee('Pendidikan Agama Islam');
    }

    public function test_koordinator_boleh_membaca_tapi_tidak_menulis_buku_guru_rumpun(): void
    {
        $status = $this->actingAs($this->koordinator)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel/'.$this->bookGuruLain->id.'/w1?guru='.$this->guruLain->id))
            ->getStatusCode();

        $this->assertSame(200, $status);

        // Menyimpan tidak diizinkan. Jalur simpan tidak meneruskan parameter
        // `guru`, sehingga buku milik guru lain tertolak lebih dulu oleh scope
        // pribadi (404) — lebih ketat daripada sekadar "hanya baca".
        $this->actingAs($this->koordinator)
            ->withSession(['sa_school_id' => $this->school->id])
            ->post($this->url('/guru-mapel/'.$this->bookGuruLain->id.'/w3'), [])
            ->assertNotFound();
    }

    public function test_koordinator_tidak_boleh_membuka_buku_rumpun_lain(): void
    {
        $this->actingAs($this->koordinator)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get($this->url('/guru-mapel/'.$this->bookGuruAgama->id.'/w1?guru='.$this->guruAgama->id))
            ->assertForbidden();
    }

    public function test_bukan_koordinator_tidak_punya_halaman_koordinator(): void
    {
        $this->actingAs($this->guruLain)
            ->withSession(['sa_school_id' => $this->school->id])
            ->get('/'.$this->guruLain->id.'/schools/guru-mapel/koordinator')
            ->assertNotFound();
    }
}
