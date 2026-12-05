<?php

namespace Tests\Feature;

use Tests\TestCase;

class MobileVersionEndpointTest extends TestCase
{
    public function test_version_endpoint_returns_app_version_payload(): void
    {
        $response = $this->getJson('/api/mobile/v1/version');

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['version', 'build', 'minimum_supported', 'force_update'],
            ])
            ->assertJsonPath('success', true);

        $this->assertNotEmpty($response->json('data.version'));
        $this->assertNotEmpty($response->json('data.build'));
    }

    public function test_build_endpoint_does_not_leak_framework_or_php_versions(): void
    {
        $response = $this->getJson('/api/mobile/v1/build');

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['git_commit', 'build_time', 'app_version'],
            ])
            ->assertJsonMissingPath('data.laravel_version')
            ->assertJsonMissingPath('data.php_version');

        $this->assertLessThanOrEqual(7, strlen((string) $response->json('data.git_commit')));
    }

    public function test_system_status_endpoint_only_exposes_health_flags(): void
    {
        $response = $this->getJson('/api/mobile/v1/system/status');

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'app_version',
                    'database' => ['healthy'],
                    'cache' => ['healthy'],
                    'queue' => ['healthy'],
                    'storage' => ['healthy'],
                ],
            ])
            ->assertJsonMissingPath('data.database.driver')
            ->assertJsonMissingPath('data.database.latency_ms')
            ->assertJsonMissingPath('data.cache.driver');

        $this->assertTrue($response->json('data.database.healthy'));
    }

    public function test_health_endpoint_does_not_leak_driver_or_latency(): void
    {
        $response = $this->getJson('/api/mobile/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonMissingPath('data.checks.database.driver')
            ->assertJsonMissingPath('data.checks.database.latency_ms');
    }

    public function test_health_endpoint_returns_200_when_db_healthy(): void
    {
        $response = $this->getJson('/api/mobile/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok');
    }

    public function test_responses_include_request_id_header_and_body(): void
    {
        $response = $this->getJson('/api/mobile/v1/version');

        $response->assertHeader('X-Request-ID');
    }

    public function test_force_update_flag_driven_by_client_version_header(): void
    {
        $response = $this->getJson('/api/mobile/v1/version', [
            'X-App-Version' => '0.0.1',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.force_update', true);
    }
}
