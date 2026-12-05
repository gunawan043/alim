<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_receive_security_headers_and_request_id(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'geolocation=(self), microphone=(), camera=(self), payment=()');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertNotEmpty($csp, 'CSP harus dikirim sebagai header yang memblokir.');
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertStringContainsString("default-src 'self';", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString('https://cdn.jsdelivr.net', $csp);
        $this->assertStringNotContainsString(
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https:;",
            $csp,
            'Script tidak boleh mengizinkan seluruh origin https.'
        );
        $this->assertStringContainsString('https://nominatim.openstreetmap.org', $csp);
        $this->assertStringContainsString('https://ws-ap1.pusher.com', $csp);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $response->headers->get('X-Request-ID')
        );
    }

    public function test_csp_can_be_switched_to_report_only(): void
    {
        config(['security.csp.report_only' => true]);

        $response = $this->get('/login');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Content-Security-Policy'));
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_session_cookie_defaults_are_hardened(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);
    }

    public function test_authenticated_responses_are_not_cacheable(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $response = $this->actingAs($user)->get('/login');

        $response->assertRedirect();
        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );
    }

    public function test_audit_log_records_the_request_id(): void
    {
        $this->get('/login');

        $log = AuditLog::create([
            'action' => 'SECURITY_TEST',
            'table_name' => 'users',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertNotEmpty($log->request_id);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $log->request_id
        );
    }

    public function test_security_preflight_command_runs(): void
    {
        $this->artisan('security:preflight')->assertSuccessful();
    }
}
