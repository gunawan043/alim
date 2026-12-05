<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\TwoFactorRecoveryCode;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('system_settings_map');
    }

    public function test_security_page_can_be_rendered_for_owner(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->get(route('user.profile.security', ['userId' => $user->id]))
            ->assertOk()
            ->assertSee('Keamanan Akun')
            ->assertSee('Sesi Web Aktif');
    }

    public function test_login_history_is_shown(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'LOGIN_SUCCESS',
            'table_name' => 'users',
            'record_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit Browser',
        ]);

        $this->actingAs($user)
            ->get(route('user.profile.security', ['userId' => $user->id]))
            ->assertOk()
            ->assertSee('Riwayat Login Terakhir')
            ->assertSee('Login Berhasil');
    }

    public function test_recovery_codes_can_be_generated_when_two_factor_is_enabled(): void
    {
        SystemSetting::set('security_2fa_enabled', '1', 'security');
        Cache::forget('system_settings_map');

        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->post(route('user.profile.security.recovery-codes', ['userId' => $user->id]))
            ->assertRedirect()
            ->assertSessionHas('recovery_codes');

        $this->assertSame(8, TwoFactorRecoveryCode::where('user_id', $user->id)->count());
        $this->assertSame(0, TwoFactorRecoveryCode::where('user_id', $user->id)->whereNotNull('used_at')->count());
    }

    public function test_totp_can_be_setup_and_confirmed(): void
    {
        SystemSetting::set('security_2fa_enabled', '1', 'security');
        Cache::forget('system_settings_map');

        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.setup', ['userId' => $user->id]))
            ->assertRedirect();

        $user->refresh();
        $secret = $user->getTotpSecret();

        $this->assertNotNull($secret);
        $this->assertNull($user->two_factor_confirmed_at);

        $this->actingAs($user)
            ->get(route('user.profile.security', ['userId' => $user->id]))
            ->assertOk();

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.confirm', ['userId' => $user->id]), [
                'totp_code' => TotpService::currentCode($secret),
            ])
            ->assertRedirect();

        $this->assertTrue($user->refresh()->hasTotpEnabled());
    }

    public function test_totp_can_be_setup_before_global_two_factor_enabled(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.setup', ['userId' => $user->id]))
            ->assertRedirect();

        $user->refresh();
        $secret = $user->getTotpSecret();

        $this->assertNotNull($secret);
        $this->assertFalse($user->hasTotpEnabled());
        $this->assertSame('0', (string) setting('security_2fa_enabled', '0'));

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.confirm', ['userId' => $user->id]), [
                'totp_code' => TotpService::currentCode($secret),
            ])
            ->assertRedirect();

        $this->assertTrue($user->refresh()->hasTotpEnabled());
    }

    public function test_confirming_totp_auto_enables_two_factor_for_super_admin(): void
    {
        $admin = User::factory()->create([
            'is_active' => true,
            'is_system_admin' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('user.profile.security.totp.setup', ['userId' => $admin->id]))
            ->assertRedirect();

        $secret = $admin->refresh()->getTotpSecret();
        $this->assertNotNull($secret);

        $this->actingAs($admin)
            ->post(route('user.profile.security.totp.confirm', ['userId' => $admin->id]), [
                'totp_code' => TotpService::currentCode($secret),
            ])
            ->assertRedirect();

        $this->assertTrue($admin->refresh()->hasTotpEnabled());
        $this->assertSame('1', (string) setting('security_2fa_enabled', '0'));
        $this->assertSame('super_admin', (string) setting('security_2fa_scope', 'all'));
    }

    public function test_confirming_totp_does_not_enable_global_policy_for_regular_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.setup', ['userId' => $user->id]))
            ->assertRedirect();

        $secret = $user->refresh()->getTotpSecret();

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.confirm', ['userId' => $user->id]), [
                'totp_code' => TotpService::currentCode($secret),
            ])
            ->assertRedirect();

        $this->assertTrue($user->refresh()->hasTotpEnabled());
        $this->assertSame('0', (string) setting('security_2fa_enabled', '0'));
    }

    public function test_recovery_codes_can_be_generated_with_totp_without_global_two_factor(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->setTotpSecret(TotpService::generateSecret(), true);

        $this->actingAs($user)
            ->post(route('user.profile.security.recovery-codes', ['userId' => $user->id]))
            ->assertRedirect()
            ->assertSessionHas('recovery_codes');

        $this->assertSame(8, TwoFactorRecoveryCode::where('user_id', $user->id)->count());
    }

    public function test_disabling_totp_requires_current_password(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->setTotpSecret(TotpService::generateSecret(), true);

        $this->actingAs($user)
            ->from(route('user.profile.security', ['userId' => $user->id]))
            ->post(route('user.profile.security.totp.disable', ['userId' => $user->id]))
            ->assertRedirect(route('user.profile.security', ['userId' => $user->id]))
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($user->refresh()->hasTotpEnabled());

        $this->actingAs($user)
            ->post(route('user.profile.security.totp.disable', ['userId' => $user->id]), [
                'current_password' => 'password',
            ])
            ->assertRedirect();

        $this->assertFalse($user->refresh()->hasTotpEnabled());
    }

    public function test_enable_two_factor_command_refuses_when_admin_has_no_totp(): void
    {
        User::factory()->create([
            'is_active' => true,
            'is_system_admin' => true,
        ]);

        $this->artisan('security:enable-2fa')
            ->expectsOutputToContain('belum memasang authenticator')
            ->assertFailed();

        $this->assertSame('0', (string) setting('security_2fa_enabled', '0'));
    }

    public function test_enable_two_factor_command_succeeds_when_admin_has_totp(): void
    {
        $admin = User::factory()->create([
            'is_active' => true,
            'is_system_admin' => true,
        ]);
        $admin->setTotpSecret(TotpService::generateSecret(), true);

        $this->artisan('security:enable-2fa', ['--scope' => 'super_admin'])
            ->expectsOutputToContain('2FA diaktifkan')
            ->assertSuccessful();

        $this->assertSame('1', (string) setting('security_2fa_enabled', '0'));
        $this->assertSame('super_admin', (string) setting('security_2fa_scope', 'all'));
    }

    public function test_other_web_session_can_be_revoked(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        DB::table('sessions')->insert([
            'id' => 'other-web-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => '',
            'last_activity' => time(),
        ]);

        $this->actingAs($user)
            ->delete(route('user.profile.security.sessions.revoke', [
                'userId' => $user->id,
                'sessionId' => 'other-web-session',
            ]))
            ->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-web-session']);
    }

    public function test_mobile_session_can_be_revoked(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $token = $user->createToken('mobile-test')->accessToken;

        $this->actingAs($user)
            ->delete(route('user.profile.security.mobile-sessions.revoke', [
                'userId' => $user->id,
                'tokenId' => $token->id,
            ]))
            ->assertRedirect();

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_other_users_security_page_is_forbidden(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);

        $this->actingAs($other)
            ->get(route('user.profile.security', ['userId' => $owner->id]))
            ->assertForbidden();
    }
}
