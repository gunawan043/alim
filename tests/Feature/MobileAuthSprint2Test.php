<?php

namespace Tests\Feature;

use App\Models\NotificationUniversal;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Support\AbilityRegistry;
use App\Support\TokenExpiration;
use App\Support\TokenName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Sprint 2 — Mobile Auth Feature Tests.
 *
 * Covers ADR-018 contract:
 *  - register / login / google / me / logout
 *  - logout-all / sessions list / update current / revoke others
 *  - expired token 401, missing token 401, invalid token 401
 *  - ability assignment from roles
 *  - token expiration wired from TokenExpiration
 *  - brute force lockout (Sprint 2 fix)
 *  - token name format from TokenName
 */
class MobileAuthSprint2Test extends TestCase
{
    use RefreshDatabase;

    private function createWali(array $attrs = []): User
    {
        $email = $attrs['email'] ?? $this->faker->unique()->safeEmail();

        $user = User::create(array_merge([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Test',
            'email' => $email,
            'password' => Hash::make('password123'),
            'is_wali' => true,
            'is_active' => true,
        ], $attrs));

        $role = Role::firstOrCreate(
            ['name' => 'wali', 'guard_name' => 'web']
        );

        if (method_exists($user, 'assignRole')) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function makeBearer(User $user): string
    {
        $new = $user->createToken('test:user:password:unknown:fp_unit', ['profile.read']);

        return $new->plainTextToken;
    }

    // ── REGISTER ────────────────────────────────────────────────────────────

    public function test_register_succeeds_and_returns_sanctum_token(): void
    {
        $payload = [
            'name' => 'Ahmad Wali',
            'email' => 'new-wali@test.id',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'no_kk' => '7301010000000001',
            'nik_wali' => '7301011508900001',
            'no_hp' => '081234567890',
            'hubungan' => 'ayah',
        ];

        $response = $this->postJson('/api/mobile/v1/auth/register', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure([
                'success', 'message', 'data' => [
                    'user', 'access_token', 'token_type',
                    'expires_in', 'expires_at', 'abilities',
                ],
            ]);

        $this->assertNotEmpty($response->json('data.access_token'));

        $row = PersonalAccessToken::query()->latest('created_at')->first();
        $this->assertNotNull($row);
        $this->assertStringStartsWith('mobile:user:password:', $row->name);
    }

    public function test_register_validation_fails_on_missing_email(): void
    {
        $response = $this->postJson('/api/mobile/v1/auth/register', [
            'name' => 'Ahmad',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_register_validation_fails_on_duplicate_email(): void
    {
        $this->createWali(['email' => 'dup@test.id']);

        $response = $this->postJson('/api/mobile/v1/auth/register', [
            'name' => 'Dup',
            'email' => 'dup@test.id',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    // ── LOGIN ───────────────────────────────────────────────────────────────

    public function test_login_succeeds_with_correct_credentials(): void
    {
        $wali = $this->createWali(['email' => 'login-ok@test.id']);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'login-ok@test.id',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer');

        $token = $response->json('data.access_token');
        $this->assertNotEmpty($token);

        $row = PersonalAccessToken::query()->where('tokenable_id', $wali->id)->latest('created_at')->first();
        $this->assertNotNull($row);
        $this->assertEquals('mobile:user:password:unknown:fp_ip_'.substr(md5((string) $this->app['request']->ip()), 0, 12), $row->name);
    }

    public function test_login_with_wrong_password_returns_validation_error(): void
    {
        $this->createWali(['email' => 'wrong@test.id']);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'wrong@test.id',
            'password' => 'NOT-correct',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_increments_failed_attempts_until_lock(): void
    {
        $wali = $this->createWali(['email' => 'lockout@test.id']);

        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/mobile/v1/auth/login', [
                'email' => 'lockout@test.id',
                'password' => 'wrong',
            ])->assertStatus(422);
        }

        $wali->refresh();
        $this->assertNotNull($wali->locked_until);
        $this->assertTrue($wali->locked_until->isFuture());

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'lockout@test.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(422);
    }

    public function test_login_inactive_account_returns_validation_error(): void
    {
        $this->createWali(['email' => 'inactive@test.id', 'is_active' => false]);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'inactive@test.id',
            'password' => 'password123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    // ── GOOGLE LOGIN ────────────────────────────────────────────────────────

    /**
     * Menganggap Google ID token sah dengan klaim yang diberikan.
     */
    private function fakeGoogleToken(string $sub, string $email, string $name = 'Google Wali'): void
    {
        $this->mock(GoogleIdTokenVerifier::class, function ($mock) use ($sub, $email, $name): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('verify')->andReturn([
                'sub' => $sub,
                'email' => $email,
                'name' => $name,
                'picture' => null,
            ]);
        });
    }

    public function test_google_login_returns_sanctum_token_for_new_user(): void
    {
        $this->fakeGoogleToken('gid-new', 'g-new@test.id');

        $response = $this->postJson('/api/mobile/v1/auth/google', [
            'name' => 'Google Wali',
            'id_token' => 'token-sah',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_new_user', true)
            ->assertJsonPath('data.token_type', 'Bearer');

        $row = PersonalAccessToken::query()->where('name', 'like', 'mobile:user:google:%')->latest('created_at')->first();
        $this->assertNotNull($row);
        $this->assertDatabaseHas('users', ['email' => 'g-new@test.id', 'google_id' => 'gid-new']);
    }

    public function test_google_login_links_existing_user(): void
    {
        $wali = $this->createWali(['email' => 'g-existing@test.id']);
        $this->fakeGoogleToken('gid-link', 'g-existing@test.id');

        $response = $this->postJson('/api/mobile/v1/auth/google', [
            'name' => 'Existing Wali',
            'id_token' => 'token-sah',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.is_new_user', false);

        $wali->refresh();
        $this->assertEquals('gid-link', $wali->google_id);
        $this->assertDatabaseHas('login_activities', ['user_id' => $wali->id, 'event' => 'login_success']);
    }

    public function test_google_login_uses_verified_email_not_request_email(): void
    {
        $victim = $this->createWali(['email' => 'korban@test.id']);
        $this->fakeGoogleToken('gid-penyerang', 'penyerang@test.id', 'Penyerang');

        $this->postJson('/api/mobile/v1/auth/google', [
            'google_id' => 'gid-penyerang',
            'email' => 'korban@test.id',
            'name' => 'Penyerang',
            'id_token' => 'token-penyerang',
        ])->assertOk()->assertJsonPath('data.is_new_user', true);

        $this->assertNull($victim->fresh()->google_id);
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $victim->id)->count());
    }

    public function test_google_login_rejects_account_bound_to_other_google_id(): void
    {
        $this->createWali(['email' => 'terikat@test.id', 'google_id' => 'gid-asli']);
        $this->fakeGoogleToken('gid-lain', 'terikat@test.id');

        $this->postJson('/api/mobile/v1/auth/google', [
            'name' => 'Wali',
            'id_token' => 'token-sah',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_google_login_rejects_invalid_token(): void
    {
        $wali = $this->createWali(['email' => 'g-target@test.id']);
        config(['services.google_mobile.client_ids' => ['client-alim.apps.googleusercontent.com']]);

        $this->postJson('/api/mobile/v1/auth/google', [
            'google_id' => 'gid-x',
            'email' => 'g-target@test.id',
            'name' => 'Penyerang',
            'id_token' => 'bukan.jwt.sah',
        ])->assertStatus(422)->assertJsonValidationErrors(['id_token']);

        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $wali->id)->count());
    }

    public function test_google_login_is_unavailable_without_client_ids(): void
    {
        config(['services.google_mobile.client_ids' => []]);

        $this->postJson('/api/mobile/v1/auth/google', [
            'google_id' => 'gid-1',
            'email' => 'siapa@test.id',
            'name' => 'Siapa',
            'id_token' => 'apa-saja',
        ])->assertStatus(503);
    }

    public function test_google_login_validation_fails(): void
    {
        $response = $this->postJson('/api/mobile/v1/auth/google', [
            'google_id' => 'gid-1',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token', 'name']);
    }

    // ── ME ──────────────────────────────────────────────────────────────────

    public function test_me_requires_token(): void
    {
        $this->getJson('/api/mobile/v1/auth/me')->assertStatus(401);
    }

    public function test_me_returns_user_profile_with_token(): void
    {
        $wali = $this->createWali(['email' => 'me@test.id']);
        $token = $this->makeBearer($wali);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->getJson('/api/mobile/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'me@test.id')
            ->assertJsonStructure(['data' => ['user', 'students']]);
    }

    // ── LOGOUT ──────────────────────────────────────────────────────────────

    public function test_logout_revokes_current_token(): void
    {
        $wali = $this->createWali(['email' => 'logout@test.id']);
        $token = $this->makeBearer($wali);

        $tokenId = $this->tokenIdFromBearer($token, $wali);
        $this->assertNotNull($tokenId);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->postJson('/api/mobile/v1/auth/logout');

        $response->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_logout_without_token_returns_401(): void
    {
        $this->postJson('/api/mobile/v1/auth/logout')->assertStatus(401);
    }

    // ── LOGOUT-ALL / SESSIONS / UPDATE / OTHERS (Sprint 2) ─────────────────

    public function test_logout_all_includes_current_device_and_keeps_foreign_sessions(): void
    {
        $wali = $this->createWali(['email' => 'all@test.id']);
        $other = $this->createWali(['email' => 'foreign@test.id']);
        $token = $this->makeBearer($wali);
        $this->makeBearer($wali);
        $this->makeBearer($other);

        $this->withToken($token)->postJson('/api/mobile/v1/auth/logout-all')
            ->assertOk()->assertJsonPath('data.revoked', 2);

        $this->assertSame(0, $wali->tokens()->count());
        $this->assertSame(1, $other->tokens()->count());
    }

    public function test_session_list_and_revoke_others_are_scoped_to_owner(): void
    {
        $wali = $this->createWali(['email' => 'devices@test.id']);
        $foreign = $this->createWali(['email' => 'second@test.id']);
        $current = $wali->createToken('mobile:user:password:ios:fp_a', ['profile.read']);
        $other = $wali->createToken('mobile:user:password:android:fp_b', ['profile.read']);
        $this->makeBearer($foreign);

        $rows = $this->withToken($current->plainTextToken)->getJson('/api/mobile/v1/auth/sessions')
            ->assertOk()->assertJsonCount(2, 'data.sessions')->json('data.sessions');
        $byId = collect($rows)->keyBy('id');
        $this->assertTrue($byId[$current->accessToken->getKey()]['current_device']);
        $this->assertFalse($byId[$other->accessToken->getKey()]['current_device']);

        $this->withToken($current->plainTextToken)->deleteJson('/api/mobile/v1/auth/sessions/others')
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->assertModelExists($current->accessToken);
        $this->assertModelMissing($other->accessToken);
        $this->assertSame(1, $foreign->tokens()->count());
    }

    public function test_notification_pagination_and_detail_are_scoped_to_owner(): void
    {
        $wali = $this->createWali(['email' => 'pages@test.id']);
        $other = $this->createWali(['email' => 'other-pages@test.id']);
        $token = $wali->createToken('mobile:user:password:android:fp_a', ['notification.read']);
        $ids = [];
        foreach ([$wali, $wali, $other] as $owner) {
            $ids[] = NotificationUniversal::withoutEvents(fn () => NotificationUniversal::create([
                'user_id' => $owner->id, 'module' => 'academic', 'type' => 'info',
                'action' => 'nilai_published', 'title' => 'Nilai', 'message' => 'Pesan', 'priority' => 'high',
            ]))->id;
        }
        $url = '/api/mobile/v1/notifications?';
        $first = $this->withToken($token->plainTextToken)->getJson($url.'limit=-1')
            ->assertOk()->assertJsonCount(1, 'data.notifications')->assertJsonPath('data.total', 2)
            ->json('data.notifications.0.id');
        $second = $this->getJson($url.'offset=1&limit=1')->assertOk()->json('data.notifications.0.id');
        $this->assertEqualsCanonicalizing([$ids[0], $ids[1]], [$first, $second]);
        $this->getJson($url.'notification_id='.$ids[0])->assertOk()
            ->assertJsonCount(1, 'data.notifications')->assertJsonPath('data.notifications.0.id', $ids[0]);
        $this->getJson($url.'notification_id='.$ids[2])->assertOk()->assertJsonCount(0, 'data.notifications');
        $this->getJson($url.'notification_id=invalid')->assertStatus(422);
        $this->assertTrue(Schema::hasIndex('notifications_universal', 'notif_mobile_feed_idx'));
    }

    public function test_notification_summary_counts_only_visible_unread_rows_in_one_query(): void
    {
        $wali = $this->createWali(['email' => 'badge@test.id']);
        $foreign = $this->createWali(['email' => 'another-badge@test.id']);
        $token = $wali->createToken('mobile:user:password:android:fp_a', ['notification.read']);
        foreach ([[], ['is_read' => true], ['is_archived' => true], ['expires_at' => now()->subDay()], ['user_id' => $foreign->id]] as $override) {
            NotificationUniversal::withoutEvents(fn () => NotificationUniversal::create($override + [
                'user_id' => $wali->id, 'module' => 'academic', 'type' => 'info',
                'action' => 'nilai_published', 'title' => 'Nilai', 'message' => 'Pesan', 'priority' => 'high',
            ]));
        }
        $db = app('db')->connection();
        $db->enableQueryLog();
        $this->withToken($token->plainTextToken)->getJson('/api/mobile/v1/notifications?summary_only=1')
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', ['unread_count' => 1]);
        $queries = collect($db->getQueryLog())->filter(fn ($row) => str_contains($row['query'], 'notifications_universal'));
        $db->disableQueryLog();
        $this->assertCount(1, $queries);
        $this->getJson('/api/mobile/v1/notifications?unread_only=1')->assertOk()
            ->assertJsonCount(1, 'data.notifications')->assertJsonPath('data.total', 1);
        $this->getJson('/api/mobile/v1/notifications')->assertOk()
            ->assertJsonCount(2, 'data.notifications')->assertJsonPath('data.unread_count', 1);
    }

    public function test_verified_session_revocation_rejects_stale_list_and_preserves_other_accounts(): void
    {
        $wali = $this->createWali(['email' => 'verified@test.id']);
        $foreign = $this->createWali(['email' => 'unrelated@test.id']);
        $token = $this->makeBearer($wali);
        $this->makeBearer($wali);
        $this->makeBearer($foreign);
        $url = '/api/mobile/v1/auth/sessions';
        $revision = $this->withToken($token)->getJson($url)->assertOk()->json('data.revision');
        $this->makeBearer($wali);
        $this->postJson($url.'/revoke-verified', ['revision' => $revision, 'target' => 'others'])
            ->assertStatus(409)->assertJsonPath('errors.code', 'SESSION_LIST_CHANGED');
        $this->assertSame(3, $wali->tokens()->count());

        $fresh = $this->getJson($url)->assertOk()->json('data');
        $this->postJson($url.'/revoke-verified', ['revision' => $fresh['revision'], 'target' => 'others'])
            ->assertOk()->assertJsonPath('data.revoked', 2);
        $this->assertSame(1, $wali->tokens()->count());
        $this->assertSame(1, $foreign->tokens()->count());
        $this->assertTrue($wali->tokens()->whereKey(collect($fresh['sessions'])->firstWhere('current_device', true)['id'])->exists());
    }

    public function test_verified_session_requires_explicit_target_and_never_revokes_current(): void
    {
        $wali = $this->createWali(['email' => 'verified-one@test.id']);
        $token = $this->makeBearer($wali);
        $this->makeBearer($wali);
        $this->makeBearer($wali);
        $url = '/api/mobile/v1/auth/sessions';
        $data = $this->withToken($token)->getJson($url)->assertOk()->json('data');
        $current = collect($data['sessions'])->firstWhere('current_device', true)['id'];
        $other = collect($data['sessions'])->firstWhere('can_revoke', true)['id'];
        $payload = ['revision' => $data['revision']];
        $this->postJson($url.'/revoke-verified', $payload)->assertStatus(422);
        $this->postJson($url.'/revoke-verified', $payload + ['target' => $current])->assertStatus(409);
        $this->assertSame(3, $wali->tokens()->count());
        $this->postJson($url.'/revoke-verified', $payload + ['target' => $other])
            ->assertOk()->assertJsonPath('data.revoked', 1);
        $this->assertFalse($wali->tokens()->whereKey($other)->exists());
        $this->assertSame(2, $wali->tokens()->count());
    }

    public function test_single_session_revocation_is_scoped_to_other_devices_of_owner(): void
    {
        $wali = $this->createWali(['email' => 'one@test.id']);
        $other = $this->createWali(['email' => 'two@test.id']);
        $current = $wali->createToken('mobile:user:password:ios:fp_a', ['profile.read']);
        $target = $wali->createToken('mobile:user:password:android:fp_b', ['profile.read']);
        $foreign = $other->createToken('mobile:user:password:android:fp_c', ['profile.read']);
        $this->withToken($current->plainTextToken);
        $url = '/api/mobile/v1/auth/sessions/';
        $this->deleteJson($url.$current->accessToken->getKey())->assertNotFound();
        $this->deleteJson($url.$foreign->accessToken->getKey())->assertNotFound();
        $this->deleteJson($url.$target->accessToken->getKey())->assertOk()->assertJsonPath('data.revoked', 1);
        $this->deleteJson($url.$target->accessToken->getKey())->assertNotFound();
        $this->assertModelExists($current->accessToken);
        $this->assertModelExists($foreign->accessToken);
        $this->assertModelMissing($target->accessToken);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $wali->getKey(),
            'action' => 'MOBILE_SESSION_REVOKED',
            'record_id' => $target->accessToken->getKey(),
        ]);
    }

    public function test_sessions_endpoint_lists_all_tokens(): void
    {
        $wali = $this->createWali(['email' => 'sessions@test.id']);

        $t1 = $this->makeBearer($wali);
        $t2 = $wali->createToken('mobile:user:password:android:fp_other', ['profile.read'])->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$t1,
            'Accept' => 'application/json',
        ])->getJson('/api/mobile/v1/auth/sessions');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.sessions');

        $sessions = $response->json('data.sessions');
        $this->assertCount(2, $sessions);
        $this->assertArrayHasKey('current_device', $sessions[0]);
    }

    public function test_sessions_requires_token(): void
    {
        $this->getJson('/api/mobile/v1/auth/sessions')->assertStatus(401);
    }

    public function test_update_current_session_changes_label(): void
    {
        $wali = $this->createWali(['email' => 'label@test.id']);
        $token = $this->makeBearer($wali);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->patchJson('/api/mobile/v1/auth/sessions/current', [
            'device_label' => 'HP Pak Kades',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.session.device_label', 'HP Pak Kades');
    }

    public function test_update_current_session_validation_requires_label(): void
    {
        $wali = $this->createWali(['email' => 'label2@test.id']);
        $token = $this->makeBearer($wali);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->patchJson('/api/mobile/v1/auth/sessions/current', []);

        $response->assertStatus(422)->assertJsonValidationErrors(['device_label']);
    }

    public function test_revoke_others_deletes_other_sessions_only(): void
    {
        $wali = $this->createWali(['email' => 'others@test.id']);

        $current = $this->makeBearer($wali);
        $currentId = $this->tokenIdFromBearer($current, $wali);

        $other1 = $wali->createToken('mobile:user:password:android:fp_a', ['profile.read'])->plainTextToken;
        $other2 = $wali->createToken('mobile:user:password:ios:fp_b', ['profile.read'])->plainTextToken;

        $otherId1 = $this->tokenIdFromBearer($other1, $wali);
        $otherId2 = $this->tokenIdFromBearer($other2, $wali);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$current,
            'Accept' => 'application/json',
        ])->deleteJson('/api/mobile/v1/auth/sessions/others');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.revoked', 2);

        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $wali->id)->count());
    }

    public function test_revoke_others_requires_token(): void
    {
        $this->deleteJson('/api/mobile/v1/auth/sessions/others')->assertStatus(401);
    }

    // ── 401 / 403 / TOKEN ABILITIES ─────────────────────────────────────────

    public function test_invalid_bearer_returns_401(): void
    {
        $this->withHeaders([
            'Authorization' => 'Bearer this-is-not-a-real-token',
            'Accept' => 'application/json',
        ])->getJson('/api/mobile/v1/auth/me')->assertStatus(401);
    }

    public function test_expired_token_returns_401(): void
    {
        $wali = $this->createWali(['email' => 'expired@test.id']);

        $new = $wali->createToken(
            'mobile:user:password:android:fp_exp',
            ['profile.read'],
            now()->subMinute()
        );

        $this->withHeaders([
            'Authorization' => 'Bearer '.$new->plainTextToken,
            'Accept' => 'application/json',
        ])->getJson('/api/mobile/v1/auth/me')->assertStatus(401);
    }

    public function test_login_response_abilities_match_role(): void
    {
        $wali = $this->createWali(['email' => 'abilities@test.id']);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'abilities@test.id',
            'password' => 'password123',
        ])->assertOk();

        $expected = AbilityRegistry::forRoles($wali->effectiveRoles());
        $this->assertEqualsCanonicalizing($expected, $response->json('data.abilities'));
    }

    public function test_login_response_expiration_matches_helper(): void
    {
        $this->createWali(['email' => 'exp@test.id']);

        $response = $this->postJson('/api/mobile/v1/auth/login', [
            'email' => 'exp@test.id',
            'password' => 'password123',
        ])->assertOk();

        $minutes = TokenExpiration::mobileDefaultMinutes();
        $expectedSeconds = $minutes === null ? null : $minutes * 60;

        $this->assertSame($expectedSeconds, $response->json('data.expires_in'));
    }

    public function test_token_name_format_helper(): void
    {
        $name = TokenName::mobile('user', 'password', 'android', 'fp_abc');
        $this->assertEquals('mobile:user:password:android:fp_abc', $name);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private function tokenIdFromBearer(string $bearer, User $user): ?string
    {
        $hash = hash('sha256', explode('|', $bearer)[1] ?? '');
        if ($hash === '') {
            return null;
        }

        $row = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $user->getKey())
            ->where('token', $hash)
            ->first();

        return $row?->getKey();
    }
}
