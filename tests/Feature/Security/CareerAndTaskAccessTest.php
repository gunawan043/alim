<?php

namespace Tests\Feature\Security;

use App\Models\GtkAdditionalTask;
use App\Models\GtkTransferRequest;
use App\Models\GtkWorkUnit;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Jenjang karir (mutasi/promosi) milik Humas Personalia; persetujuan
 * mutasi hanya oleh Kepala Personalia/Pimpinan. Tugas tambahan satuan
 * kerja hanya diatur pimpinan satuan, tidak untuk dirinya sendiri.
 */
class CareerAndTaskAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private function transferRequest(School $school, User $target, User $requester): GtkTransferRequest
    {
        return GtkTransferRequest::create([
            'user_id' => $target->id,
            'to_work_unit_id' => $school->work_unit_id,
            'requested_by' => $requester->id,
            'status' => 'PENDING',
        ]);
    }

    private function joinWorkUnit(User $user, string $workUnitId): void
    {
        GtkWorkUnit::create(['user_id' => $user->id, 'work_unit_id' => $workUnitId, 'jabatan' => 'Anggota', 'is_primary' => true]);
    }

    public function test_teacher_cannot_open_or_decide_career_transfers(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');
        $mutasi = $this->transferRequest($school, $guru, $guru);

        $this->actingAs($guru)
            ->get(route('user.jenjang-karir.mutasi.index', ['userId' => $guru->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->post(route('user.jenjang-karir.mutasi.reject', ['userId' => $guru->id, 'id' => $mutasi->id]))
            ->assertForbidden();

        $this->assertSame('PENDING', $mutasi->fresh()->status);
    }

    public function test_only_personalia_head_can_decide_transfer(): void
    {
        $school = $this->makeSchool();
        $staf = $this->makeEmployee($school, 'Staf Personalia', 'Humas Personalia', 10);
        $kepala = $this->makeEmployee($school, 'Kepala Humas & Personalia', 'Humas Personalia', 10);
        $guru = $this->makeEmployee($school, 'Guru');
        $mutasi = $this->transferRequest($school, $guru, $staf);

        $this->actingAs($staf)
            ->post(route('user.jenjang-karir.mutasi.reject', ['userId' => $staf->id, 'id' => $mutasi->id]))
            ->assertForbidden();

        $this->actingAs($kepala)
            ->post(route('user.jenjang-karir.mutasi.reject', ['userId' => $kepala->id, 'id' => $mutasi->id]))
            ->assertRedirect();

        $this->assertSame('REJECTED', $mutasi->fresh()->status);
    }

    public function test_regular_member_cannot_assign_additional_tasks(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');
        $this->joinWorkUnit($guru, $school->work_unit_id);

        $this->actingAs($guru)
            ->post(route('user.schools.satuan-kerja.additional-tasks.store', ['userId' => $guru->id, 'workUnitId' => $school->work_unit_id]), [
                'user_id' => $guru->id,
                'nama_tugas' => 'Wali Kelas',
            ])
            ->assertForbidden();

        $this->assertSame(0, GtkAdditionalTask::count());
    }

    public function test_leader_cannot_assign_task_to_self_and_outsider_is_blocked(): void
    {
        $school = $this->makeSchool();
        $kepala = $this->makeEmployee($school, 'Kepala Satuan Pendidikan');
        $this->joinWorkUnit($kepala, $school->work_unit_id);

        $this->actingAs($kepala)
            ->post(route('user.schools.satuan-kerja.additional-tasks.store', ['userId' => $kepala->id, 'workUnitId' => $school->work_unit_id]), [
                'user_id' => $kepala->id,
                'nama_tugas' => 'Wali Kelas',
            ])
            ->assertForbidden();

        $guru = $this->makeEmployee($school, 'Guru');
        $status = $this->actingAs($kepala)
            ->post(route('user.schools.satuan-kerja.additional-tasks.store', ['userId' => $kepala->id, 'workUnitId' => $school->work_unit_id]), [
                'user_id' => $guru->id,
                'nama_tugas' => 'Wali Kelas',
            ])
            ->status();
        $this->assertNotSame(403, $status);

        $otherSchool = $this->makeSchool('Sekolah Lain');
        $guruLain = $this->makeEmployee($otherSchool, 'Guru');

        $this->actingAs($kepala)
            ->post(route('user.schools.satuan-kerja.additional-tasks.store', ['userId' => $kepala->id, 'workUnitId' => $otherSchool->work_unit_id]), [
                'user_id' => $guruLain->id,
                'nama_tugas' => 'Wali Kelas',
            ])
            ->assertForbidden();
    }
}
