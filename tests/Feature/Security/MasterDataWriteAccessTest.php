<?php

namespace Tests\Feature\Security;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Data induk lintas sekolah (tahun ajaran, satuan kerja, master jabatan)
 * hanya boleh diubah System/Super Admin atau role pemilik modul.
 */
class MasterDataWriteAccessTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnit = WorkUnit::create(['name' => 'Unit Uji', 'code' => 'UJI-MD', 'type' => 'Unit Akademik', 'is_active' => true]);
        $this->school = School::create(['work_unit_id' => $workUnit->id, 'npsn' => '55555555', 'name' => 'Sekolah Uji']);
    }

    private function employee(string $roleName = 'Satuan Pendidikan'): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['level' => 8]);
        $user = User::create([
            'name' => 'Pegawai '.Str::random(5),
            'email' => Str::random(8).'@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        DB::table('gtk_employments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'status_kepegawaian' => 'GTY',
            'jenis_gtk' => 'Tenaga Kependidikan',
            'jabatan' => 'Guru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function academicYear(bool $active): AcademicYear
    {
        return AcademicYear::create([
            'name' => $active ? '2026/2027' : '2025/2026',
            'semester' => 'ganjil',
            'is_active' => $active,
            'start_date' => $active ? '2026-07-01' : '2025-07-01',
            'end_date' => $active ? '2027-06-30' : '2026-06-30',
        ]);
    }

    public function test_employee_cannot_switch_or_delete_global_academic_year(): void
    {
        $current = $this->academicYear(true);
        $old = $this->academicYear(false);
        $user = $this->employee();

        $this->actingAs($user)->patch("/{$user->id}/academic-years/{$old->id}/toggle-active")->assertForbidden();
        $this->actingAs($user)->delete("/{$user->id}/academic-years/{$current->id}")->assertForbidden();

        $this->assertTrue((bool) $current->fresh()->is_active);
        $this->assertFalse((bool) $old->fresh()->is_active);
    }

    public function test_toggle_active_no_longer_accepts_get(): void
    {
        $old = $this->academicYear(false);
        $user = $this->employee();
        $user->forceFill(['is_system_admin' => true])->save();

        $status = $this->actingAs($user)->get("/{$user->id}/academic-years/{$old->id}/toggle-active")->status();
        $this->assertContains($status, [404, 405]);
        $this->assertFalse((bool) $old->fresh()->is_active);
    }

    public function test_system_admin_can_switch_academic_year(): void
    {
        $current = $this->academicYear(true);
        $old = $this->academicYear(false);
        $admin = $this->employee();
        $admin->forceFill(['is_system_admin' => true])->save();

        $this->actingAs($admin)->patch("/{$admin->id}/academic-years/{$old->id}/toggle-active")->assertRedirect();

        $this->assertTrue((bool) $old->fresh()->is_active);
        $this->assertFalse((bool) $current->fresh()->is_active);
    }

    public function test_employee_cannot_delete_work_unit(): void
    {
        $target = WorkUnit::create(['name' => 'Unit Target', 'code' => 'TGT', 'type' => 'Unit Akademik', 'is_active' => true]);
        $user = $this->employee();

        $this->actingAs($user)->delete("/{$user->id}/work-units/{$target->id}")->assertForbidden();
        $this->actingAs($user)->delete("/{$user->id}/master-data/satuan-kerja/{$target->id}")->assertForbidden();

        $this->assertNotNull(WorkUnit::find($target->id));
    }

    public function test_employee_cannot_change_master_positions_but_personalia_can_reach_it(): void
    {
        $user = $this->employee();

        $this->actingAs($user)->post("/{$user->id}/master-data/jabatan", ['name' => 'Jabatan Liar'])->assertForbidden();

        $personalia = $this->employee('Humas Personalia');
        $response = $this->actingAs($personalia)->post("/{$personalia->id}/master-data/jabatan", ['name' => 'Jabatan Resmi']);
        $this->assertNotSame(403, $response->status());
    }
}
