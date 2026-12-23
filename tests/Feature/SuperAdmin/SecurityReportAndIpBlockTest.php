<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\AuditLog;
use App\Models\FailedLoginAttempt;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityReportAndIpBlockTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_report_shows_failed_sources_and_privileged_actions(): void
    {
        $admin = User::factory()->create(['is_active' => true, 'is_system_admin' => true]);
        foreach (range(1, 3) as $i) {
            LoginActivity::create(['event' => 'login_failed', 'email' => 'sasaran@alim.test', 'ip_address' => '203.0.113.9']);
        }
        LoginActivity::create(['event' => 'login_success', 'email' => $admin->email, 'ip_address' => '198.51.100.1', 'user_id' => $admin->id]);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'view_as.login_as']);

        $response = $this->actingAs($admin)->get(route('user.sa.security-report.index', ['userId' => $admin->id]));

        $response->assertOk()
            ->assertSee('203.0.113.9')
            ->assertSee('sasaran@alim.test')
            ->assertSee('Login As pengguna')
            ->assertSee('data-admin-without-totp="'.$admin->id.'"', false);
    }

    public function test_security_report_is_forbidden_for_regular_users(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->get(route('user.sa.security-report.index', ['userId' => $user->id]))
            ->assertForbidden();
    }

    public function test_blocked_ip_cannot_use_mobile_login(): void
    {
        FailedLoginAttempt::create([
            'ip_address' => '127.0.0.1',
            'attempts' => 10,
            'locked_until' => now()->addMinutes(15),
            'locked_reason' => 'ip',
            'last_attempt_at' => now(),
        ]);

        $this->postJson('/api/mobile/v1/auth/login', ['email' => 'wali@alim.test', 'password' => 'rahasia123'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'IP_BLOCKED');
    }

    public function test_unblocked_ip_reaches_mobile_login_validation(): void
    {
        $this->postJson('/api/mobile/v1/auth/login', [])
            ->assertStatus(422);
    }
}
