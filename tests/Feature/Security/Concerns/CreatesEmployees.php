<?php

namespace Tests\Feature\Security\Concerns;

use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pembuat data pegawai untuk tes otorisasi. Level role mengikuti
 * RoleSeeder produksi (Satuan Pendidikan = 3, Asrama = 4, UKS = 5, ...).
 */
trait CreatesEmployees
{
    protected function makeSchool(string $name = 'Sekolah Uji', array $attrs = []): School
    {
        $workUnit = WorkUnit::create([
            'name' => 'Unit '.$name,
            'code' => 'U-'.Str::upper(Str::random(5)),
            'type' => 'Unit Akademik',
            'is_active' => true,
        ]);

        return School::create(array_merge([
            'work_unit_id' => $workUnit->id,
            'npsn' => (string) random_int(10000000, 99999999),
            'name' => $name,
        ], $attrs));
    }

    protected function makeEmployee(School $school, string $jabatan = 'Guru', string $roleName = 'Satuan Pendidikan', int $level = 3): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['level' => $level]);
        $user = User::create([
            'name' => $jabatan.' '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => $jabatan,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    protected function makeAdmin(School $school): User
    {
        $admin = $this->makeEmployee($school, 'Operator Sistem');
        $admin->forceFill(['is_system_admin' => true])->save();

        return $admin;
    }
}
