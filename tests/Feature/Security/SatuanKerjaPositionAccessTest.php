<?php

namespace Tests\Feature\Security;

use App\Models\GtkWorkUnit;
use App\Models\Role;
use App\Models\School;
use App\Models\StructuralPosition;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ubah jabatan di satuan kerja memicu sinkron role, jadi tidak boleh
 * dilakukan pegawai tanpa izin atau untuk dirinya sendiri.
 */
class SatuanKerjaPositionAccessTest extends TestCase
{
    use RefreshDatabase;

    private WorkUnit $workUnit;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workUnit = WorkUnit::create(['name' => 'Unit Jabatan', 'code' => 'UJ-01', 'type' => 'Unit Akademik', 'level' => 5, 'hierarchy_level' => 5, 'is_active' => true]);
        $this->school = School::create(['work_unit_id' => $this->workUnit->id, 'npsn' => '66666666', 'name' => 'Sekolah Jabatan']);
    }

    private function member(string $jabatan = 'Guru'): User
    {
        $role = Role::firstOrCreate(['name' => 'Satuan Pendidikan', 'guard_name' => 'web'], ['level' => 8]);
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
            'jenis_gtk' => 'Pendidik',
            'jabatan' => $jabatan,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        GtkWorkUnit::create(['user_id' => $user->id, 'work_unit_id' => $this->workUnit->id, 'jabatan' => $jabatan, 'is_primary' => true]);

        return $user;
    }

    public function test_member_without_permission_cannot_promote_self(): void
    {
        $user = $this->member();
        $kepala = StructuralPosition::create(['code' => 'KSP', 'name' => 'Kepala Satuan Pendidikan', 'level' => 5, 'hierarchy_level' => 5, 'is_active' => true]);
        $url = "/{$user->id}/schools/satuan-kerja/{$this->workUnit->id}/jabatan";

        $this->actingAs($user)->postJson("{$url}/{$user->id}/update", ['jabatan_id' => $kepala->id])->assertForbidden();
        $this->actingAs($user)->postJson("{$url}/mass-update", ['ids' => [$user->id], 'jabatan_id' => $kepala->id])->assertForbidden();

        $this->assertSame('Guru', DB::table('gtk_employments')->where('user_id', $user->id)->value('jabatan'));
    }

    public function test_member_without_permission_cannot_change_colleague(): void
    {
        $user = $this->member();
        $colleague = $this->member();
        $kepala = StructuralPosition::create(['code' => 'KSP2', 'name' => 'Kepala Satuan Pendidikan', 'level' => 5, 'hierarchy_level' => 5, 'is_active' => true]);

        $this->actingAs($user)
            ->postJson("/{$user->id}/schools/satuan-kerja/{$this->workUnit->id}/jabatan/{$colleague->id}/update", ['jabatan_id' => $kepala->id])
            ->assertForbidden();

        $this->assertSame('Guru', DB::table('gtk_employments')->where('user_id', $colleague->id)->value('jabatan'));
    }

    public function test_system_admin_can_change_position(): void
    {
        $admin = $this->member('Operator');
        $admin->forceFill(['is_system_admin' => true])->save();
        $target = $this->member();
        $wali = StructuralPosition::create(['code' => 'WK', 'name' => 'Wali Kelas', 'level' => 5, 'hierarchy_level' => 5, 'is_active' => true]);

        $this->actingAs($admin)
            ->postJson("/{$admin->id}/schools/satuan-kerja/{$this->workUnit->id}/jabatan/{$target->id}/update", ['jabatan_id' => $wali->id])
            ->assertOk();

        $this->assertSame('Wali Kelas', DB::table('gtk_employments')->where('user_id', $target->id)->value('jabatan'));
    }
}
