<?php

namespace Tests\Feature\Mobile;

use App\Mail\AccountDeletionLinkMail;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function createWali(array $attrs = []): User
    {
        return User::create(array_merge([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Hapus',
            'email' => 'wali-'.Str::random(6).'@test.id',
            'password' => Hash::make('password123'),
            'is_wali' => true,
            'is_active' => true,
            'no_hp' => '081234567890',
        ], $attrs));
    }

    private function bearer(User $user): string
    {
        return $user->createToken('test:user:password:unknown:fp_unit', ['profile.read'])->plainTextToken;
    }

    public function test_app_request_deactivates_account_and_revokes_all_tokens(): void
    {
        $user = $this->createWali();
        $token = $this->bearer($user);
        $this->bearer($user);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/mobile/v1/auth/account-deletion', ['reason' => 'Anak sudah lulus']);

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending');

        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $user->id)->count());

        $deletion = AccountDeletionRequest::where('user_id', $user->id)->sole();
        $this->assertSame('app', $deletion->source);
        $this->assertSame('Anak sudah lulus', $deletion->reason);
        $this->assertTrue($deletion->scheduled_for->isSameDay(now()->addDays(AccountDeletionService::GRACE_DAYS)));
    }

    public function test_app_request_requires_authentication(): void
    {
        $this->postJson('/api/mobile/v1/auth/account-deletion')->assertStatus(401);
    }

    public function test_app_request_validates_reason_length(): void
    {
        $user = $this->createWali();

        $this->withHeader('Authorization', 'Bearer '.$this->bearer($user))
            ->postJson('/api/mobile/v1/auth/account-deletion', ['reason' => str_repeat('a', 301)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_deactivated_account_cannot_log_in_with_password_or_google(): void
    {
        $user = $this->createWali(['google_id' => 'gid-123']);
        app(AccountDeletionService::class)->request($user, AccountDeletionRequest::SOURCE_APP);

        $this->postJson('/api/mobile/v1/auth/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertStatus(422);

        $this->mock(\App\Services\Auth\GoogleIdTokenVerifier::class, function ($mock) use ($user): void {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('verify')->andReturn([
                'sub' => 'gid-123',
                'email' => $user->email,
                'name' => 'Wali Hapus',
                'picture' => null,
            ]);
        });

        $this->postJson('/api/mobile/v1/auth/google', [
            'name' => 'Wali Hapus',
            'id_token' => 'token-sah',
        ])->assertStatus(422);
    }

    public function test_purge_anonymizes_account_after_grace_period(): void
    {
        $user = $this->createWali();
        $email = $user->email;
        app(AccountDeletionService::class)->request($user, AccountDeletionRequest::SOURCE_APP, 'alasan');

        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertSame($email, $user->fresh()->email, 'Belum lewat masa tenggang');

        $this->travel(AccountDeletionService::GRACE_DAYS + 1)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();

        $purged = User::withTrashed()->find($user->id);
        $this->assertTrue($purged->trashed());
        $this->assertSame('Akun dihapus', $purged->name);
        $this->assertNotSame($email, $purged->email);
        $this->assertNull($purged->no_hp);

        $deletion = AccountDeletionRequest::where('user_id', $user->id)->sole();
        $this->assertSame('completed', $deletion->status);
        $this->assertNull($deletion->reason);
    }

    public function test_purge_cancels_when_admin_reactivated_account(): void
    {
        $user = $this->createWali();
        app(AccountDeletionService::class)->request($user, AccountDeletionRequest::SOURCE_APP);
        $user->forceFill(['is_active' => true])->save();

        $this->travel(AccountDeletionService::GRACE_DAYS + 1)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();

        $this->assertFalse($user->fresh()->trashed());
        $this->assertSame('cancelled', AccountDeletionRequest::where('user_id', $user->id)->sole()->status);
    }

    public function test_public_pages_render(): void
    {
        $this->get('/privasi')->assertOk()->assertSee('Kebijakan Privasi Aplikasi ALIM');
        $this->get('/privacy')->assertRedirect('/privasi');
        $this->get('/hapus-akun')->assertOk()->assertSee('Hapus Akun Aplikasi ALIM');
    }

    public function test_web_form_mails_signed_link_only_to_existing_wali(): void
    {
        Mail::fake();
        $user = $this->createWali();

        $this->post('/hapus-akun', ['email' => $user->email])
            ->assertRedirect('/hapus-akun')
            ->assertSessionHas('status', 'sent');
        Mail::assertSent(AccountDeletionLinkMail::class, fn ($mail) => $mail->hasTo($user->email));

        // Email tak terdaftar: respons sama, tanpa email.
        Mail::fake();
        $this->post('/hapus-akun', ['email' => 'tidak-ada@test.id'])->assertSessionHas('status', 'sent');
        Mail::assertNothingSent();

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_signed_link_confirms_deletion_via_post_only(): void
    {
        $user = $this->createWali();
        $url = URL::temporarySignedRoute('public.hapus-akun.confirm', now()->addHour(), ['user' => $user->id]);

        $this->get($url)->assertOk()->assertSee('Hapus akun saya');
        $this->assertTrue($user->fresh()->is_active, 'GET tidak boleh menghapus');

        $this->post($url, ['reason' => 'pindah'])->assertOk()->assertSee('Permintaan Diterima');
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame('web', AccountDeletionRequest::where('user_id', $user->id)->sole()->source);
    }

    public function test_unsigned_or_tampered_link_is_rejected(): void
    {
        $user = $this->createWali();

        $this->get('/hapus-akun/konfirmasi/'.$user->id)->assertStatus(403);
        $this->post('/hapus-akun/konfirmasi/'.$user->id)->assertStatus(403);
        $this->assertTrue($user->fresh()->is_active);
    }
}
