<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\GoogleIdTokenException;
use App\Services\Auth\GoogleIdTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Verifikasi Google ID token memakai kunci RSA lokal yang disajikan sebagai
 * JWKS palsu, sehingga tanda tangan, issuer, audience dan email_verified
 * benar-benar diperiksa.
 */
class GoogleIdTokenVerifierTest extends TestCase
{
    private const CLIENT_ID = 'alim-mobile.apps.googleusercontent.com';

    private string $privateKey = '';

    protected function setUp(): void
    {
        parent::setUp();

        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($resource, $this->privateKey);
        $details = openssl_pkey_get_details($resource);

        $b64 = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        Cache::forget('auth:google:jwks');
        Http::fake([
            'www.googleapis.com/*' => Http::response(['keys' => [[
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'kid' => 'kunci-uji',
                'n' => $b64($details['rsa']['n']),
                'e' => $b64($details['rsa']['e']),
            ]]]),
        ]);

        config(['services.google_mobile.client_ids' => [self::CLIENT_ID]]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function token(array $overrides = []): string
    {
        return JWT::encode(array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1234567890',
            'email' => 'Wali@Example.com',
            'email_verified' => true,
            'name' => 'Wali Uji',
            'iat' => time(),
            'exp' => time() + 600,
        ], $overrides), $this->privateKey, 'RS256', 'kunci-uji');
    }

    public function test_valid_token_returns_verified_claims(): void
    {
        $claims = app(GoogleIdTokenVerifier::class)->verify($this->token());

        $this->assertSame('1234567890', $claims['sub']);
        $this->assertSame('wali@example.com', $claims['email']);
        $this->assertSame('Wali Uji', $claims['name']);
    }

    public function test_token_for_other_audience_is_rejected(): void
    {
        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($this->token(['aud' => 'aplikasi-lain.apps.googleusercontent.com']));
    }

    public function test_token_from_other_issuer_is_rejected(): void
    {
        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($this->token(['iss' => 'https://evil.example.com']));
    }

    public function test_unverified_email_is_rejected(): void
    {
        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($this->token(['email_verified' => false]));
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($this->token(['iat' => time() - 7200, 'exp' => time() - 3600]));
    }

    public function test_token_signed_with_other_key_is_rejected(): void
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($other, $otherKey);
        $forged = JWT::encode([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1',
            'email' => 'korban@example.com',
            'email_verified' => true,
            'exp' => time() + 600,
        ], $otherKey, 'RS256', 'kunci-uji');

        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($forged);
    }

    public function test_verification_fails_closed_without_client_ids(): void
    {
        config(['services.google_mobile.client_ids' => []]);

        $this->assertFalse(app(GoogleIdTokenVerifier::class)->isConfigured());
        $this->expectException(GoogleIdTokenException::class);

        app(GoogleIdTokenVerifier::class)->verify($this->token());
    }
}
