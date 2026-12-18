<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\GtkEmployment;
use App\Models\GtkWorkUnit;
use App\Models\GradeLevel;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzPackage;
use App\Models\TeacherAdminBook;
use App\Models\User;
use App\Models\WorkUnit;
use App\Services\TahfidzAccess;
use App\Services\TahfidzSubjectResolver;
use Database\Seeders\TahfidzFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Departemen Tahfidz mengisi nilai tahfidz lintas sekolah pada halaman w3 —
 * setara guru pengampu halaqah, tetapi hanya untuk buku mapel tahfidz.
 */
class TahfidzDepartemenInputNilaiTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private AcademicYear $year;

    private StudyGroup $class;

    private User $departemen;

    private User $guru;

    private TahfidzGroup $group;

    private Student $santri;

    private TeacherAdminBook $tahfidzBook;

    private TeacherAdminBook $umumBook;

    protected function setUp(): void
    {
        parent::setUp();

        \App\Models\Permission::firstOrCreate(['name' => 'impersonate_role', 'guard_name' => 'web']);

        $unit = WorkUnit::create([
            'name' => 'SD IT Uji Departemen Nilai', 'code' => 'SD-DPN',
            'type' => 'Unit Akademik', 'is_active' => true,
        ]);

        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '30303030', 'name' => 'SD IT Uji Departemen Nilai',
        ]);

        $this->year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);

        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 4, 'name' => 'Kelas 4',
            'fase' => 'B', 'is_active' => true,
        ]);

        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $this->year->id,
            'grade_level_id' => $grade->id, 'name' => '4A', 'code' => '4A', 'is_active' => true,
        ]);

        $this->seed(TahfidzFoundationSeeder::class);

        $this->guru = User::create([
            'name' => 'Guru Pengampu Halaqah', 'email' => 'guru.halaqah@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        GtkEmployment::create([
            'user_id' => $this->guru->id, 'jenis_gtk' => 'guru',
            'jabatan' => 'Guru Tahfidz', 'status_kepegawaian' => 'tetap',
        ]);
        GtkWorkUnit::create([
            'user_id' => $this->guru->id, 'work_unit_id' => $unit->id,
            'jabatan' => 'Guru Tahfidz', 'is_primary' => true,
        ]);
        $this->guru->assignRole(Role::firstOrCreate(['name' => 'Guru', 'guard_name' => 'web']));

        $this->departemen = User::create([
            'name' => 'Pengawas Departemen Tahfidz', 'email' => 'departemen.nilai@test.local',
            'password' => bcrypt('password'), 'is_active' => true,
        ]);
        // Middleware employee.access mensyaratkan akun GTK punya kepegawaian.
        // Observer GtkEmployment menyinkronkan ulang role, jadi role dipasang
        // SETELAH kepegawaian dibuat.
        GtkEmployment::create([
            'user_id' => $this->departemen->id, 'jenis_gtk' => 'Pendidik',
            'jabatan' => 'Staf Departemen Tahfidz', 'status_kepegawaian' => 'tetap',
        ]);
        $this->departemen->assignRole(Role::firstOrCreate(['name' => 'Departemen Tahfidz', 'guard_name' => 'web']));

        $this->group = TahfidzGroup::create([
            'work_unit_id' => $unit->id, 'school_id' => $this->school->id,
            'study_group_id' => $this->class->id, 'academic_year_id' => $this->year->id,
            'tahfidz_package_id' => TahfidzPackage::firstOrFail()->id,
            'name' => 'Halaqah 4A', 'code' => '4A-DPN', 'gender' => 'putri',
            'teacher_id' => $this->guru->id, 'is_active' => true,
        ]);

        $this->santri = Student::create([
            'school_id' => $this->school->id, 'name' => 'Santri Nilai Departemen',
            'nisn' => '1111111111', 'nis' => 'N-1', 'gender' => 'P', 'status' => 'active',
        ]);

        TahfidzGroupMember::create([
            'tahfidz_group_id' => $this->group->id, 'student_id' => $this->santri->id,
            'academic_year_id' => $this->year->id, 'join_date' => '2026-07-01', 'status' => 'aktif',
        ]);
        StudentClassHistory::create([
            'student_id' => $this->santri->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'is_active' => true,
        ]);

        $tahfidz = Subject::create([
            'school_id' => $this->school->id, 'code' => 'THF', 'name' => "Tahfidzul Qur'an",
            'category' => 'nasional', 'is_active' => true,
            'penilaian_format' => TahfidzSubjectResolver::FORMAT_TAHFIDZ,
        ]);
        $umum = Subject::create([
            'school_id' => $this->school->id, 'code' => 'MTK', 'name' => 'Matematika',
            'category' => 'nasional', 'is_active' => true, 'penilaian_format' => 'umum',
        ]);

        $this->tahfidzBook = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->guru->id,
            'subject_id' => $tahfidz->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);

        $this->umumBook = TeacherAdminBook::create([
            'school_id' => $this->school->id, 'teacher_id' => $this->guru->id,
            'subject_id' => $umum->id, 'study_group_id' => $this->class->id,
            'academic_year_id' => $this->year->id, 'semester' => 'ganjil', 'is_active' => true,
        ]);
    }

    public function test_departemen_dapat_mengisi_nilai_halaqah(): void
    {
        $this->assertTrue(
            app(TahfidzAccess::class)->canInputSetoran($this->departemen, $this->group),
            'Departemen Tahfidz harus dianggap berwenang mengisi nilai halaqah.'
        );
    }

    public function test_departemen_membuka_halaman_w3_tahfidz_tanpa_403(): void
    {
        $response = $this->actingAs($this->departemen)
            ->get(route('user.schools.guru-mapel.w3', [
                'userId' => $this->departemen->id,
                'adminBookId' => $this->tahfidzBook->id,
                'group_id' => $this->group->id,
            ]));

        $response->assertOk();
        $response->assertSee('Simpan Nilai');
    }

    public function test_departemen_dapat_menyimpan_nilai_tahfidz(): void
    {
        $this->actingAs($this->departemen)
            ->post(route('user.schools.guru-mapel.w3.store', [
                'userId' => $this->departemen->id,
                'adminBookId' => $this->tahfidzBook->id,
            ]), [
                'tahfidz_group_id' => $this->group->id,
                'scores' => [
                    $this->santri->id => ['ziyadah' => 88, 'rabt' => 80, 'tikrar' => 75],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tahfidz_gradebook_scores', [
            'student_id' => $this->santri->id,
        ]);
    }

    public function test_departemen_dapat_menyimpan_absensi_halaqah(): void
    {
        $this->actingAs($this->departemen)
            ->post(route('user.schools.guru-mapel.w1.store', [
                'userId' => $this->departemen->id,
                'adminBookId' => $this->tahfidzBook->id,
            ]), [
                'tahfidz_group_id' => $this->group->id,
                'attendance_date' => '2026-12-04',
                'status' => [$this->santri->id => 'hadir'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('tahfidz_group_attendances', [
            'tahfidz_group_id' => $this->group->id,
            'student_id' => $this->santri->id,
            'status' => 'hadir',
        ]);
    }

    public function test_departemen_melihat_daftar_buku_halaqah(): void
    {
        $response = $this->actingAs($this->departemen)
            ->get(route('user.schools.guru-mapel.index', ['userId' => $this->departemen->id]));

        $response->assertOk();
        $response->assertSee('Halaqah 4A')->assertSee('Presensi lintas halaqah')
            ->assertDontSee('<span>Absensi Halaqah</span>', false)
            ->assertDontSee('Dashboard QC Tahfidz');
        $this->assertSame(1, substr_count($response->getContent(), '<span>Buku Nilai</span>'));
    }

    public function test_buku_departemen_membuka_presensi_dengan_konteks_halaqah(): void
    {
        $params = ['userId' => $this->departemen->id, 'adminBookId' => $this->tahfidzBook->id];
        $w1 = route('user.schools.guru-mapel.w1', $params);
        $url = $w1.'?group_id='.$this->group->id;
        $this->actingAs($this->departemen)
            ->get(route('user.schools.guru-mapel.index', ['userId' => $this->departemen->id]))
            ->assertOk()->assertSee($url, false);
        $this->get($url)->assertOk()->assertSee($this->santri->name)
            ->assertDontSee(route('user.schools.guru-mapel.w5', $params), false);
        $this->get($w1)->assertForbidden();
        $this->post($w1, ['attendance_date' => '2026-12-04', 'status' => [$this->santri->id => 'hadir']])
            ->assertForbidden();
        $this->get(route('user.schools.guru-mapel.w1', [
            'userId' => $this->departemen->id, 'adminBookId' => $this->umumBook->id, 'group_id' => $this->group->id,
        ]))->assertForbidden();
    }

    public function test_departemen_tidak_boleh_mengisi_buku_mapel_umum(): void
    {
        $this->actingAs($this->departemen)
            ->post(route('user.schools.guru-mapel.w3.store', [
                'userId' => $this->departemen->id,
                'adminBookId' => $this->umumBook->id,
            ]), [
                'sumatif' => [
                    $this->santri->id => ['sts' => 80, 'sas' => 80],
                ],
            ])
            ->assertForbidden();
    }
}
