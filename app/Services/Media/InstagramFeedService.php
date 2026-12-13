<?php

namespace App\Services\Media;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Postingan terbaru akun Instagram resmi pondok untuk Beranda aplikasi wali.
 *
 * Sumber: Instagram API (graph.instagram.com) dengan access token akun
 * profesional pondok. Token tidak pernah dikirim ke aplikasi. Urutan token:
 * system_settings `instagram_access_token` (terenkripsi, diperbarui oleh
 * `instagram:refresh-token`) lalu env INSTAGRAM_ACCESS_TOKEN.
 *
 * Hasil di-cache; bila Instagram gagal, data terakhir yang berhasil dipakai.
 * Tanpa token → daftar kosong (aplikasi menampilkan kartu profil saja).
 */
class InstagramFeedService
{
    public const SETTING_KEY = 'instagram_access_token';

    private const CACHE_KEY = 'instagram_feed:v1';

    private const LAST_GOOD_KEY = 'instagram_feed:last_good';

    private const POST_LIMIT = 10;

    /**
     * @return array{handle: string, profile_url: string, posts: list<array<string, mixed>>}
     */
    public function feed(): array
    {
        $handle = (string) config('services.instagram.handle', 'ponpesabuhurairah');

        return [
            'handle' => $handle,
            'profile_url' => "https://www.instagram.com/{$handle}/",
            'posts' => $this->posts(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function posts(): array
    {
        $token = $this->token();

        if ($token === null) {
            return [];
        }

        $minutes = (int) config('services.instagram.cache_minutes', 60);

        return Cache::remember(self::CACHE_KEY, now()->addMinutes($minutes), function () use ($token) {
            $posts = $this->fetch($token);

            if ($posts === null) {
                return Cache::get(self::LAST_GOOD_KEY, []);
            }

            Cache::forever(self::LAST_GOOD_KEY, $posts);

            return $posts;
        });
    }

    /**
     * @return list<array<string, mixed>>|null null bila permintaan gagal
     */
    private function fetch(string $token): ?array
    {
        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->get($this->graphUrl().'/me/media', [
                    'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                    'limit' => self::POST_LIMIT,
                    'access_token' => $token,
                ]);

            if (! $response->successful()) {
                Log::warning('InstagramFeed: permintaan gagal.', ['status' => $response->status()]);

                return null;
            }

            return collect($response->json('data', []))
                ->map(fn (array $item) => $this->formatPost($item))
                ->filter(fn (array $post) => $post['image_url'] !== null)
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('InstagramFeed: galat koneksi.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function formatPost(array $item): array
    {
        $type = (string) ($item['media_type'] ?? 'IMAGE');
        $image = $type === 'VIDEO' ? ($item['thumbnail_url'] ?? null) : ($item['media_url'] ?? null);

        return [
            'id' => (string) ($item['id'] ?? ''),
            'image_url' => is_string($image) && $image !== '' ? $image : null,
            'caption' => Str::limit(trim((string) ($item['caption'] ?? '')), 160),
            'permalink' => (string) ($item['permalink'] ?? ''),
            'media_type' => in_array($type, ['IMAGE', 'VIDEO', 'CAROUSEL_ALBUM'], true) ? $type : 'IMAGE',
            'published_at' => $item['timestamp'] ?? null,
        ];
    }

    /**
     * Perpanjang token long-lived (berlaku 60 hari) dan simpan terenkripsi.
     */
    public function refreshToken(): bool
    {
        $token = $this->token();

        if ($token === null) {
            return false;
        }

        try {
            $response = Http::timeout(10)->acceptJson()->get($this->graphUrl().'/refresh_access_token', [
                'grant_type' => 'ig_refresh_token',
                'access_token' => $token,
            ]);

            $fresh = $response->json('access_token');

            if (! $response->successful() || ! is_string($fresh) || $fresh === '') {
                Log::warning('InstagramFeed: gagal memperbarui token.', ['status' => $response->status()]);

                return false;
            }

            SystemSetting::set(self::SETTING_KEY, Crypt::encryptString($fresh), 'integration');
            Cache::forget(self::CACHE_KEY);

            return true;
        } catch (\Throwable $e) {
            Log::warning('InstagramFeed: galat saat memperbarui token.', ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function token(): ?string
    {
        $stored = SystemSetting::get(self::SETTING_KEY);

        if (is_string($stored) && $stored !== '') {
            try {
                return Crypt::decryptString($stored);
            } catch (\Throwable) {
                Log::warning('InstagramFeed: token tersimpan tidak dapat dibaca.');
            }
        }

        $env = config('services.instagram.access_token');

        return is_string($env) && $env !== '' ? $env : null;
    }

    private function graphUrl(): string
    {
        return rtrim((string) config('services.instagram.graph_url', 'https://graph.instagram.com'), '/');
    }
}
