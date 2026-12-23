<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Pegawai tingkat sekolah tanpa sekolah terdeteksi tidak boleh jatuh ke
 * tampilan "semua sekolah"; unit pondok tetap lintas sekolah.
 */
class SchoolContextFailClosedTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private function userWithoutSchool(string $roleName, int $level): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['level' => $level]);
        $user = User::create([
            'name' => 'Tanpa Sekolah '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_school_staff_without_school_is_blocked_from_student_data(): void
    {
        $this->makeSchool();
        $guru = $this->userWithoutSchool('Satuan Pendidikan', 3);

        $this->actingAs($guru)
            ->get(route('user.mutations-out.index', ['userId' => $guru->id]))
            ->assertForbidden();
    }

    public function test_school_staff_with_school_is_not_blocked(): void
    {
        $school = $this->makeSchool();
        $tu = $this->makeEmployee($school, 'Staf Tata Usaha');

        $status = $this->actingAs($tu)
            ->get(route('user.mutations-out.index', ['userId' => $tu->id]))
            ->status();

        $this->assertNotSame(403, $status);
    }

    public function test_pondok_unit_without_school_is_not_blocked_by_context(): void
    {
        $this->makeSchool();
        $urt = $this->userWithoutSchool('Unit Rumah Tangga', 11);

        $status = $this->actingAs($urt)
            ->get(route('user.dashboard', ['userId' => $urt->id]))
            ->status();

        $this->assertNotSame(403, $status);
    }
}
