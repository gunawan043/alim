<?php

namespace Tests\Feature\Dashboard;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Security\Concerns\CreatesEmployees;
use Tests\TestCase;

/**
 * Setelah login setiap unit mendarat di berandanya sendiri, bukan 404.
 */
class HomeRedirectTest extends TestCase
{
    use CreatesEmployees;
    use RefreshDatabase;

    public function test_units_without_role_dashboard_land_on_their_own_home(): void
    {
        $school = $this->makeSchool();
        $expected = [
            'Departemen Bahasa' => [7, 'user.bahasa.dashboard'],
            'Perpustakaan' => [8, 'user.perpustakaan.index'],
            'Teknologi Informasi' => [13, 'sarpras.user.dashboard'],
            'Unit Pelayanan Gizi' => [14, 'sarpras.user.dashboard'],
        ];

        foreach ($expected as $role => [$level, $routeName]) {
            $user = $this->makeEmployee($school, 'Staf', $role, $level);

            $this->actingAs($user)
                ->get('/')
                ->assertRedirect(route($routeName, ['userId' => $user->id]));
        }
    }

    public function test_fallback_gtk_dashboard_keeps_user_prefix(): void
    {
        $school = $this->makeSchool();
        $user = $this->makeEmployee($school, 'Staf', 'Unit Tanpa Beranda', 30);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('user.dashboard.gtk', ['userId' => $user->id]));

        $this->actingAs($user)
            ->get(route('user.dashboard.gtk', ['userId' => $user->id]))
            ->assertOk();
    }
}
