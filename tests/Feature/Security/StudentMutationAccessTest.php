<?php

namespace Tests\Feature\Security;

use App\Models\Student;
use App\Models\StudentMutationOut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Mutasi keluar/lulus/DO menonaktifkan santri: hanya pimpinan satuan atau
 * Tata Usaha yang boleh menyusun, menyetujui, menolak, atau menghapusnya.
 */
class StudentMutationAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    private function mutation($school, string $status = 'submitted'): StudentMutationOut
    {
        $student = Student::withoutGlobalScopes()->create([
            'school_id' => $school->id,
            'nisn' => (string) random_int(100000000, 999999999),
            'name' => 'Santri Mutasi',
            'gender' => 'L',
            'status' => 'active',
        ]);

        return StudentMutationOut::create([
            'student_id' => $student->id,
            'school_id' => $school->id,
            'out_type' => 'mutation',
            'status' => $status,
            'student_name' => $student->name,
        ]);
    }

    public function test_teacher_cannot_decide_or_delete_mutations(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');
        $submitted = $this->mutation($school);
        $draft = $this->mutation($school, 'draft');

        $this->actingAs($guru)
            ->post(route('user.mutations-out.approve', ['userId' => $guru->id, 'mutationUuid' => $submitted->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->post(route('user.mutations-out.reject', ['userId' => $guru->id, 'mutationUuid' => $submitted->id]), ['rejection_reason' => 'x'])
            ->assertForbidden();
        $this->actingAs($guru)
            ->post(route('user.mutations-out.bulk', ['userId' => $guru->id]), ['action' => 'approve', 'ids' => [$submitted->id]])
            ->assertForbidden();
        $this->actingAs($guru)
            ->delete(route('user.mutations-out.destroy', ['userId' => $guru->id, 'mutationUuid' => $draft->id]))
            ->assertForbidden();

        $this->assertSame('submitted', $submitted->fresh()->status);
        $this->assertNotNull($draft->fresh());
    }

    public function test_tata_usaha_can_reject_mutation(): void
    {
        $school = $this->makeSchool();
        $tu = $this->makeEmployee($school, 'Staf Tata Usaha');
        $submitted = $this->mutation($school);

        $this->actingAs($tu)
            ->post(route('user.mutations-out.reject', ['userId' => $tu->id, 'mutationUuid' => $submitted->id]), ['rejection_reason' => 'Berkas kurang'])
            ->assertRedirect();

        $this->assertSame('rejected', $submitted->fresh()->status);
    }
}
