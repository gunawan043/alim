<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\System\SystemHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Konsol Sistem: halaman monitoring tidak boleh gagal di driver selain MySQL,
 * pemeriksaan kesehatan tampil, dan aksi yang mengubah keadaan memakai POST.
 */
class SystemConsoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_page_renders_on_sqlite_with_health_checks(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('system.monitoring'));

        $response->assertOk()
            ->assertSee('Pemeriksaan Kesehatan')
            ->assertSee('data-health-check="database"', false)
            ->assertSee('data-health-check="cache"', false)
            ->assertSee('data-health-check="queue"', false);
    }

    public function test_monitoring_is_forbidden_for_non_admin(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->get(route('system.monitoring'))->assertForbidden();
    }

    public function test_database_info_is_driver_aware(): void
    {
        $info = app(SystemHealthService::class)->databaseInfo();

        $this->assertSame('sqlite', $info['driver']);
        $this->assertIsInt($info['tables']);
        $this->assertGreaterThan(0, $info['tables']);
    }

    public function test_stale_queue_is_reported_as_warning(): void
    {
        config(['queue.default' => 'database']);

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes(SystemHealthService::QUEUE_STALE_MINUTES + 5)->timestamp,
            'created_at' => now()->subMinutes(SystemHealthService::QUEUE_STALE_MINUTES + 5)->timestamp,
        ]);

        $checks = collect(app(SystemHealthService::class)->checks())->keyBy('key');

        $this->assertSame('warning', $checks['queue']['status']);
        $this->assertStringContainsString('worker', $checks['queue']['detail']);
    }

    public function test_debug_mode_in_production_is_danger(): void
    {
        config(['app.debug' => true]);
        $this->app['env'] = 'production';

        $service = app(SystemHealthService::class);
        $checks = collect($service->checks())->keyBy('key');

        $this->assertSame('danger', $checks['debug']['status']);
        $this->assertSame('danger', $service->overall($service->checks()));
    }

    public function test_clear_cache_requires_post_and_is_audited(): void
    {
        $admin = $this->admin();
        Cache::put('stage-d-key', 'value', 60);

        $this->actingAs($admin)
            ->get('/'.$admin->id.'/sa/system-settings/clear-cache')
            ->assertClientError();
        $this->assertSame('value', Cache::get('stage-d-key'));

        $this->actingAs($admin)
            ->post(route('user.sa.system-settings.clear-cache', ['userId' => $admin->id]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(Cache::get('stage-d-key'));
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'system.cache_cleared']);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_active' => true, 'is_system_admin' => true]);
    }
}
