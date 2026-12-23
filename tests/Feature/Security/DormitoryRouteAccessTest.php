<?php

namespace Tests\Feature\Security;

use App\Models\Dormitory;
use App\Models\HumasAnnouncement;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Models\WorkUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Semua route `asrama/{asramaUuid}/…` hanya untuk pengguna yang ditugaskan
 * ke asrama itu (atau pimpinan berizin lintas asrama).
 */
class DormitoryRouteAccessTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Dormitory $own;

    private Dormitory $other;

    private User $head;

    protected function setUp(): void
    {
        parent::setUp();

        $workUnit = WorkUnit::create(['name' => 'Unit Asrama', 'code' => 'UA-01', 'type' => 'Unit Asrama', 'is_active' => true]);
        $this->school = School::create(['work_unit_id' => $workUnit->id, 'npsn' => '77777777', 'name' => 'Pondok Uji', 'boarding_type' => 'boarding']);
        $this->head = $this->employee('Kepala Asrama Putra');

        $this->own = Dormitory::create([
            'work_unit_id' => $workUnit->id, 'school_id' => $this->school->id, 'code' => 'A-01',
            'name' => 'Asrama Sendiri', 'gender' => 'putra', 'capacity' => 10, 'is_active' => true,
            'head_id' => $this->head->id,
        ]);
        $this->other = Dormitory::create([
            'work_unit_id' => $workUnit->id, 'school_id' => $this->school->id, 'code' => 'B-01',
            'name' => 'Asrama Lain', 'gender' => 'putri', 'capacity' => 10, 'is_active' => true,
        ]);
    }

    private function employee(string $jabatan, string $roleName = 'Satuan Pendidikan', int $level = 3): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web'], ['level' => $level]);
        $user = User::create([
            'name' => $jabatan.' '.Str::random(4),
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
            'jabatan' => $jabatan,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_head_cannot_open_or_broadcast_to_other_dormitory(): void
    {
        $base = "/{$this->head->id}/asrama/{$this->other->id}";

        $this->actingAs($this->head)->get("{$base}/informasi")->assertForbidden();
        $this->actingAs($this->head)->get("{$base}/broadcast")->assertForbidden();
        $this->actingAs($this->head)->post("{$base}/broadcast", [
            'title' => 'Pengumuman palsu',
            'content' => 'Isi',
            'audience' => 'wali',
        ])->assertForbidden();

        $this->assertSame(0, HumasAnnouncement::query()->where('dormitory_id', $this->other->id)->count());
    }

    public function test_unassigned_employee_is_blocked(): void
    {
        $guru = $this->employee('Guru');

        $this->actingAs($guru)->get("/{$guru->id}/asrama/{$this->own->id}/informasi")->assertForbidden();
    }

    public function test_school_staff_role_level_does_not_grant_cross_dormitory_access(): void
    {
        $tu = $this->employee('Staf Tata Usaha', 'Satuan Pendidikan', 3);

        $this->actingAs($tu)->get("/{$tu->id}/asrama/{$this->other->id}/broadcast")->assertForbidden();
    }

    public function test_leadership_can_open_any_dormitory(): void
    {
        $mudir = $this->employee('Mudir', 'Pimpinan', 2);

        $status = $this->actingAs($mudir)->get("/{$mudir->id}/asrama/{$this->other->id}/informasi")->status();

        $this->assertNotSame(403, $status);
    }

    public function test_head_can_open_own_dormitory(): void
    {
        $status = $this->actingAs($this->head)->get("/{$this->head->id}/asrama/{$this->own->id}/informasi")->status();

        $this->assertNotSame(403, $status);
    }
}
