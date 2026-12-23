<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Modul rekrutmen (data pelamar, status seleksi, konversi ke pegawai)
 * hanya untuk Personalia dan admin.
 */
class RecruitmentAccessTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_teacher_cannot_open_or_change_recruitment(): void
    {
        $school = $this->makeSchool();
        $guru = $this->makeEmployee($school, 'Guru');

        $this->actingAs($guru)
            ->get(route('user.ats.applications.index', ['userId' => $guru->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->get(route('user.ats.candidates.index', ['userId' => $guru->id]))
            ->assertForbidden();
        $this->actingAs($guru)
            ->post(route('user.ats.settings.update', ['userId' => $guru->id]), [])
            ->assertForbidden();
        $this->actingAs($guru)
            ->get(route('user.recruitment.index', ['userId' => $guru->id]))
            ->assertForbidden();
    }

    public function test_personalia_passes_the_recruitment_gate(): void
    {
        $school = $this->makeSchool();
        $personalia = $this->makeEmployee($school, 'Kepala Humas & Personalia', 'Humas Personalia', 10);

        $status = $this->actingAs($personalia)
            ->get(route('user.ats.candidates.index', ['userId' => $personalia->id]))
            ->status();

        $this->assertNotSame(403, $status);
    }
}
