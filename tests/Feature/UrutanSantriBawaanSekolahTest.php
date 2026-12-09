<?php

namespace Tests\Feature;

use App\Http\Controllers\NilaiKelasController;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\User;
use App\Models\WorkUnit;
use App\Support\StudentOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Urutan daftar santri adalah setelan satuan pendidikan. Hanya TU/Waka/KSP
 * yang boleh mengubahnya; wali kelas dan guru mapel hanya memakai pilihan
 * tampilan `?sort=`. Server wajib menolak, bukan hanya menyembunyikan tombol.
 */
class UrutanSantriBawaanSekolahTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private StudyGroup $class;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = WorkUnit::create(['name' => 'Unit Urutan', 'code' => 'UT-UR', 'type' => 'Unit Akademik', 'is_active' => true]);
        $this->school = School::create([
            'work_unit_id' => $unit->id, 'npsn' => '80808094', 'name' => 'Sekolah Urutan',
        ]);
        $year = AcademicYear::create([
            'name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true,
            'start_date' => '2026-07-01', 'end_date' => '2027-06-30',
        ]);
        $grade = GradeLevel::create([
            'school_id' => $this->school->id, 'level' => 7, 'name' => 'Kelas 7',
            'fase' => 'D', 'is_active' => true,
        ]);
        $this->class = StudyGroup::create([
            'school_id' => $this->school->id, 'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id, 'name' => '7A', 'code' => '7A', 'is_active' => true,
        ]);
    }

    public function test_guru_biasa_ditolak_menyimpan_urutan_bawaan(): void
    {
        $guru = $this->makeUser('Guru Urutan', 'guru.urutan@test.local');

        $this->assertFalse(NilaiKelasController::canManageNilaiSettings($guru->id));
        $this->assertFalse(NilaiKelasController::canManageStudentOrderFor($guru->id));

        $this->expectException(HttpException::class);

        $this->controller()->studentOrderSettings(
            Request::create('/', 'POST', ['order' => StudentOrder::NAME]),
            $guru->id,
            $this->class->id,
        );
    }

    public function test_admin_sistem_menyimpan_urutan_untuk_sekolah_rombel(): void
    {
        $admin = $this->makeUser('Admin Urutan', 'admin.urutan@test.local');
        $this->assignRole($admin, 'Super Admin');
        $admin = $admin->fresh();

        // Bawaan awal belum diatur → NIS.
        $this->assertSame(StudentOrder::NIS, StudentOrder::defaultFor($this->school->id));

        $this->controller()->studentOrderSettings(
            Request::create('/', 'POST', ['order' => StudentOrder::NAME]),
            $admin->id,
            $this->class->id,
        );

        $this->assertSame(StudentOrder::NAME, StudentOrder::defaultFor($this->school->id));
    }

    private function controller(): NilaiKelasController
    {
        return app(NilaiKelasController::class);
    }

    /**
     * Tabel roles memakai UUID tanpa auto-increment, jadi peran dibuat
     * manual (findOrCreate Spatie tidak mengisi id).
     */
    private function assignRole(User $user, string $roleName): void
    {
        $roleId = DB::table('roles')->where('name', $roleName)->value('id');

        if (! $roleId) {
            $roleId = (string) Str::uuid();
            DB::table('roles')->insert([
                'id' => $roleId, 'name' => $roleName,
                'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId, 'model_id' => $user->id, 'model_type' => User::class,
        ]);
    }

    private function makeUser(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email,
            'password' => bcrypt('password'), 'is_active' => true,
        ]);

        $roleId = DB::table('roles')->where('name', 'Satuan Pendidikan')->value('id');
        if (! $roleId) {
            $roleId = (string) Str::uuid();
            DB::table('roles')->insert([
                'id' => $roleId, 'name' => 'Satuan Pendidikan',
                'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId, 'model_id' => $user->id, 'model_type' => User::class,
        ]);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id,
            'school_id' => $this->school->id, 'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Pendidik', 'jabatan' => 'Guru',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->fresh();
    }
}
