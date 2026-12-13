<?php

namespace Tests\Feature\Mobile;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Media\InstagramFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WaliInstagramFeedTest extends TestCase
{
    use RefreshDatabase;

    private function wali(): User
    {
        return User::factory()->create(['is_active' => true, 'is_wali' => true]);
    }

    public function test_without_token_returns_profile_without_posts(): void
    {
        config(['services.instagram.access_token' => null]);
        Http::fake();
        $wali = $this->wali();
        Sanctum::actingAs($wali, ['*']);

        $this->getJson('/api/mobile/v1/'.$wali->id.'/wali/instagram')
            ->assertOk()
            ->assertJsonPath('data.handle', 'ponpesabuhurairah')
            ->assertJsonPath('data.profile_url', 'https://www.instagram.com/ponpesabuhurairah/')
            ->assertJsonCount(0, 'data.posts');

        Http::assertNothingSent();
    }

    public function test_posts_are_fetched_formatted_and_token_is_not_exposed(): void
    {
        config(['services.instagram.access_token' => 'rahasia-token']);
        Cache::flush();
        Http::fake([
            'graph.instagram.com/*' => Http::response(['data' => [
                ['id' => '1', 'caption' => 'Muroja\'ah pagi', 'media_type' => 'IMAGE', 'media_url' => 'https://cdn.test/1.jpg', 'permalink' => 'https://www.instagram.com/p/1/', 'timestamp' => '2026-12-10T08:00:00+0000'],
                ['id' => '2', 'caption' => 'Video kajian', 'media_type' => 'VIDEO', 'media_url' => 'https://cdn.test/2.mp4', 'thumbnail_url' => 'https://cdn.test/2.jpg', 'permalink' => 'https://www.instagram.com/p/2/'],
            ]]),
        ]);
        $wali = $this->wali();
        Sanctum::actingAs($wali, ['*']);

        $response = $this->getJson('/api/mobile/v1/'.$wali->id.'/wali/instagram')
            ->assertOk()
            ->assertJsonCount(2, 'data.posts')
            ->assertJsonPath('data.posts.0.image_url', 'https://cdn.test/1.jpg')
            ->assertJsonPath('data.posts.1.image_url', 'https://cdn.test/2.jpg')
            ->assertJsonPath('data.posts.1.media_type', 'VIDEO');

        $this->assertStringNotContainsString('rahasia-token', $response->getContent());
    }

    public function test_failed_request_falls_back_to_last_good_posts(): void
    {
        config(['services.instagram.access_token' => 'token']);
        Cache::flush();
        Cache::forever('instagram_feed:last_good', [['id' => 'lama', 'image_url' => 'https://cdn.test/lama.jpg']]);
        Http::fake(['graph.instagram.com/*' => Http::response([], 500)]);

        $feed = app(InstagramFeedService::class)->feed();

        $this->assertSame('lama', $feed['posts'][0]['id']);
    }

    public function test_refresh_token_stores_encrypted_token(): void
    {
        config(['services.instagram.access_token' => 'token-lama']);
        Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'token-baru'])]);

        $this->artisan('instagram:refresh-token')->assertSuccessful();

        $stored = SystemSetting::get(InstagramFeedService::SETTING_KEY);
        $this->assertNotSame('token-baru', $stored);
        $this->assertSame('token-baru', Crypt::decryptString($stored));
    }
}
