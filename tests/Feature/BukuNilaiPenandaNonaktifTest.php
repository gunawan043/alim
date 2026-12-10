<?php

namespace Tests\Feature;

use App\Authorization\ValueObjects\ScopeKey;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Penanda `is_active` pada buku nilai HANYA berarti "buku ganda warisan
 * data lama". Penanda itu tidak boleh menghilangkan buku dari Buku Nilai
 * Saya, dan sinkronisasi SK tidak boleh memasangnya pada buku berisi nilai.
 */
class BukuNilaiPenandaNonaktifTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $ay;

    private StudyGroup $group;

    private Subject $ipa;

    private User $guru;

    private string $decreeId;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnitId = (string) Str::uuid();
        DB::table('work_units')->insert([
            'id' => $workUnitId,
            'name' => 'Unit Uji Penanda Buku',
            'code' => 'UUPB',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->school = School::create([
            'work_unit_id' => $workUnitId,
            'npsn' => '77776666',
            'name' => 'Sekolah Uji Penanda Buku',
            'school_level' => 'SMP',
            'is_active' => true,
        ]);

        $this->ay = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id,
            'level' => 9,
            'name' => 'Kelas 9',
            'code' => 'IX',
            'fase' => 'D',
            'is_active' => true,
        ]);

        $this->group = StudyGroup::create([
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'grade_level_id' => $grade->id,
            'name' => '9A',
            'code' => '9A',
            'is_active' => true,
        ]);

        $this->ipa = Subject::create([
            'school_id' => $this->school->id,
            'code' => 'IPA',
            'name' => 'Ilmu Pengetahuan Alam',
            'credit_hours' => 3,
            'is_active' => true,
        ]);

        $this->guru = $this->makeUser('Guru IPA', 'guru.ipa@test.local');

        $this->decreeId = (string) Str::uuid();
        DB::table('institution_decrees')->insert([
            'id' => $this->decreeId,
            'decree_number' => 'TEST/PENANDA/001',
            'decree_type' => 'teaching_assignment',
            'title' => 'SK Pembagian Tugas Mengajar (Uji Penanda Buku)',
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'issued_date' => now()->format('Y-m-d'),
            'effective_date' => now()->format('Y-m-d'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_buku_bertanda_nonaktif_tidak_tampil_di_daftar_utama(): void
    {
        $this->assign($this->guru, 2);

        // Buku dibuat observer penugasan; penanda diubah langsung seperti
        // data warisan yang tertinggal dari sinkronisasi SK lama.
        $book = TeacherAdminBook::where('teacher_id', $this->guru->id)->firstOrFail();
        $book->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($this->guru)
            ->get('/'.$this->guru->id.'/schools/guru-mapel');

        $response->assertOk();
        $response->assertDontSee($book->id);
    }

    public function test_buku_bertanda_nonaktif_tampil_di_tab_buku_nilai_lampau(): void
    {
        $this->assign($this->guru, 2);

        $book = TeacherAdminBook::where('teacher_id', $this->guru->id)->firstOrFail();
        $book->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($this->guru)
            ->get('/'.$this->guru->id.'/schools/guru-mapel?arsip=1');

        $response->assertOk();
        // Tetap dapat dibaca guru pemiliknya, hanya dipindah ke tab arsip.
        $response->assertSee($book->id);
        $response->assertSee('Buku ganda lama');
    }

    public function test_buku_periode_lampau_bertanda_nonaktif_tetap_masuk_arsip(): void
    {
        $lampau = AcademicYear::create([
            'name' => '2025/2026',
            'semester' => 'genap',
            'is_active' => false,
            'start_date' => '2026-01-05',
            'end_date' => '2026-06-05',
        ]);

        TeacherAdminBook::create([
            'teacher_id' => $this->guru->id,
            'subject_id' => $this->ipa->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $lampau->id,
            'semester' => 'genap',
            'school_id' => $this->school->id,
            'is_active' => false,
        ]);

        $this->assertSame(
            1,
            TeacherAdminBook::where('teacher_id', $this->guru->id)
                ->where('academic_year_id', $lampau->id)
                ->count()
        );

        $response = $this->actingAs($this->guru)
            ->get('/'.$this->guru->id.'/schools/guru-mapel?arsip=1');

        $response->assertOk();
        $response->assertSee('2025/2026');
    }

    public function test_guru_pengganti_dengan_buku_kosong_tidak_menonaktifkan_buku_berisi_nilai(): void
    {
        // Guru lama mengampu IPA 9A dan sudah mengisi nilai.
        $this->assign($this->guru, 2);

        $bukuLama = TeacherAdminBook::where('teacher_id', $this->guru->id)->firstOrFail();

        $santri = \App\Models\Student::create([
            'school_id' => $this->school->id,
            'name' => 'Santri Uji',
            'nisn' => '1234567890',
            'gender' => 'P',
            'is_active' => true,
        ]);

        DB::table('admin_nilai_sumatif')->insert([
            'id' => (string) Str::uuid(),
            'admin_book_id' => $bukuLama->id,
            'student_id' => $santri->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            's1' => 85,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Guru baru masuk SK dengan buku sendiri pada konteks yang sama
        // (buku kembar warisan data lama: context_key dikosongkan agar
        // indeks unik konteks tidak menolak baris kedua).
        $guruBaru = $this->makeUser('Guru IPA Baru', 'guru.ipa.baru@test.local');

        $bukuLama->forceFill(['context_key' => null])->save();

        TeacherAdminBook::create([
            'teacher_id' => $guruBaru->id,
            'subject_id' => $this->ipa->id,
            'study_group_id' => $this->group->id,
            'academic_year_id' => $this->ay->id,
            'semester' => 'ganjil',
            'school_id' => $this->school->id,
            'is_active' => true,
            'context_key' => TeacherAdminBook::contextKeyFor(
                $this->ipa->id,
                $this->group->id,
                $this->ay->id,
                'ganjil',
            ),
        ]);

        $this->assign($guruBaru, 2);

        $this->assertTrue(
            (bool) $bukuLama->fresh()->is_active,
            'Buku yang sudah berisi nilai tidak boleh ditandai nonaktif.'
        );
    }

    private function assign(User $teacher, int $hours): TeachingAssignment
    {
        return TeachingAssignment::create([
            'decree_id' => $this->decreeId,
            'teacher_id' => $teacher->id,
            'school_id' => $this->school->id,
            'academic_year_id' => $this->ay->id,
            'study_group_id' => $this->group->id,
            'subject_id' => $this->ipa->id,
            'weekly_hours' => $hours,
            'status' => 'active',
        ]);
    }

    private function makeUser(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_system_admin' => false,
        ]);

        $user->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'jabatan' => 'Guru Mapel',
            'status_kepegawaian' => 'GTY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permission_snapshots')->insert([
            'user_id' => $user->id,
            'scope_key' => ScopeKey::fromComponents(
                schoolId: $this->school->id,
                academicYearId: 'global',
                roleDimension: implode(',', $user->fresh()->effectiveRoles()) ?: 'default',
                tenantId: 'local',
            )->value,
            'scope_school_id' => $this->school->id,
            'fingerprint' => hash('sha256', $user->id.'snapshot'),
            'permissions' => json_encode(['jadwalkbm.read']),
            'revoked' => json_encode([]),
            'is_current' => 1,
            'created_at' => now(),
            'archived_at' => null,
        ]);

        return $user->fresh();
    }
}
