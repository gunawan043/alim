<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Data kesehatan santri di modul UKS hanya untuk petugas UKS dan admin;
 * Pimpinan hanya membaca.
 */
class UksAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_teacher_cannot_open_or_change_health_data(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');

        $this->actingAs($guru)
            ->get(route('user.uks.immunizations.index', ['userId' => $guru->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->get(route('user.uks.clinic.queue', ['userId' => $guru->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->post(route('user.uks.medicine-inventory.store', ['userId' => $guru->id]), [])
            ->assertForbidden();
    }

    public function test_uks_staff_by_role_or_additional_task_passes_the_gate(): void
    {
        $school = $this->makeSchool();
        $staf = $this->makeEmployee($school, 'Perawat', 'UKS', 5);
        $adminTugas = $this->makeEmployee($school, 'Admin UKS Putri');

        foreach ([$staf, $adminTugas] as $user) {
            $status = $this->actingAs($user)
                ->get(route('user.uks.immunizations.index', ['userId' => $user->id]))
                ->status();
            $this->assertNotSame(403, $status);
        }
    }

    public function test_leadership_can_read_but_not_write(): void
    {
        $school = $this->makeSchool();
        $pimpinan = $this->makeEmployee($school, 'Mudir', 'Pimpinan', 2);

        $status = $this->actingAs($pimpinan)
            ->get(route('user.uks.health-checkups.index', ['userId' => $pimpinan->id]))
            ->status();
        $this->assertNotSame(403, $status);

        $this->actingAs($pimpinan)
            ->post(route('user.uks.medicine-inventory.store', ['userId' => $pimpinan->id]), [])
            ->assertForbidden();
    }
}
