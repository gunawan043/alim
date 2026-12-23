<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Memverifikasi Google ID token (JWT RS256) dari aplikasi mobile.
 *
 * Token wajib ditandatangani kunci publik Google, diterbitkan oleh
 * accounts.google.com, ditujukan (aud) ke salah satu client ID ALIM, belum
 * kedaluwarsa, dan emailnya sudah diverifikasi Google. Tanpa client ID yang
 * dikonfigurasi, verifikasi selalu gagal (fail closed).
 */
class GoogleIdTokenVerifier
{
    private const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const JWKS_CACHE_KEY = 'auth:google:jwks';

    private const JWKS_CACHE_SECONDS = 3600;

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /**
     * @return bool True bila minimal satu client ID Google dikonfigurasi.
     */
    public function isConfigured(): bool
    {
        return $this->clientIds() !== [];
    }

    /**
     * @return array{sub: string, email: string, name: ?string, picture: ?string}
     *
     * @throws GoogleIdTokenException Token tidak sah, kedaluwarsa, atau bukan untuk ALIM.
     */
    public function verify(string $idToken): array
    {
        $clientIds = $this->clientIds();
        if ($clientIds === []) {
            throw new GoogleIdTokenException('Login Google belum dikonfigurasi.');
        }

        try {
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($this->jwks()));
        } catch (Throwable $e) {
            throw new GoogleIdTokenException('Token Google tidak sah.', previous: $e);
        }

        $issuer = (string) ($claims['iss'] ?? '');
        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? array_map('strval', $audience) : [(string) $audience];
        $emailVerified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! in_array($issuer, self::ISSUERS, true)
            || array_intersect($audiences, $clientIds) === []
            || empty($claims['sub'])
            || empty($claims['email'])
            || ! $emailVerified) {
            throw new GoogleIdTokenException('Token Google tidak sah.');
        }

        return [
            'sub' => (string) $claims['sub'],
            'email' => mb_strtolower((string) $claims['email']),
            'name' => isset($claims['name']) ? (string) $claims['name'] : null,
            'picture' => isset($claims['picture']) ? (string) $claims['picture'] : null,
        ];
    }

    /**
     * @return list<string>
     */
    private function clientIds(): array
    {
        return array_values(array_filter(array_map(
            'trim',
            (array) config('services.google_mobile.client_ids', [])
        )));
    }

    /**
     * @return array{keys: list<array<string, mixed>>}
     */
    private function jwks(): array
    {
        return Cache::remember(self::JWKS_CACHE_KEY, self::JWKS_CACHE_SECONDS, function (): array {
            $response = Http::timeout(5)->acceptJson()->get(self::JWKS_URL);
            $keys = $response->json();

            if (! $response->successful() || ! is_array($keys) || empty($keys['keys'])) {
                throw new RuntimeException('Kunci publik Google tidak dapat diambil.');
            }

            return $keys;
        });
    }
}
