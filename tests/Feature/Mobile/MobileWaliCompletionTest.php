<?php

namespace Tests\Feature\Mobile;

use App\Models\NotificationPreference;
use App\Models\PasswordOtp;
use App\Models\User;
use App\Services\Notifications\WhatsAppGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pelengkap aplikasi wali: reset password lewat OTP WhatsApp dan preferensi
 * topik notifikasi.
 */
class MobileWaliCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function wali(array $attrs = []): User
    {
        return User::create(array_merge([
            'id' => (string) Str::uuid(),
            'name' => 'Wali Uji',
            'email' => Str::random(8).'@test.id',
            'password' => Hash::make('password-lama-1'),
            'is_wali' => true,
            'is_active' => true,
            'no_hp' => '0812 3456 7890',
        ], $attrs));
    }

    /** Gateway palsu: tangkap kode OTP dari isi pesan. */
    private function fakeGateway(?string &$otp): void
    {
        $this->partialMock(WhatsAppGatewayService::class, function ($mock) use (&$otp) {
            $mock->shouldReceive('send')->andReturnUsing(function ($phone, $message) use (&$otp) {
                // Pesan keamanan lain juga lewat WA — simpan hanya kode OTP.
                if (preg_match('/\*(\d{6})\*/', $message, $m)) {
                    $otp = $m[1];
                }

                return true;
            });
        });
    }

    public function test_whatsapp_otp_resets_password_and_revokes_tokens(): void
    {
        $user = $this->wali();
        $user->createToken('lama', ['profile.read']);
        $otp = null;
        $this->fakeGateway($otp);

        $this->postJson('/api/mobile/v1/auth/forgot-password/whatsapp', ['no_hp' => '+62 812-3456-7890'])
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertNotNull($otp);

        $this->postJson('/api/mobile/v1/auth/reset-password/whatsapp', [
            'no_hp' => '081234567890',
            'otp' => $otp,
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('PasswordBaru123', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, PasswordOtp::where('user_id', $user->id)->count());
    }

    public function test_reset_code_cannot_be_used_twice(): void
    {
        $user = $this->wali();
        $otp = null;
        $this->fakeGateway($otp);
        $this->postJson('/api/mobile/v1/auth/forgot-password/whatsapp', ['no_hp' => '081234567890'])
            ->assertOk();
        $this->assertNotNull($otp);
        $payload = [
            'no_hp' => '081234567890',
            'otp' => $otp,
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ];
        $this->postJson('/api/mobile/v1/auth/reset-password/whatsapp', $payload)->assertOk();
        $user->createToken('baru', ['profile.read']);
        $this->postJson('/api/mobile/v1/auth/reset-password/whatsapp', $payload)
            ->assertUnprocessable();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_unknown_number_gets_same_generic_response(): void
    {
        $otp = null;
        $this->fakeGateway($otp);

        $this->postJson('/api/mobile/v1/auth/forgot-password/whatsapp', ['no_hp' => '081999999999'])
            ->assertOk()
            ->assertJsonPath('message', 'Jika nomor terdaftar, kode OTP akan dikirim lewat WhatsApp.');
        $this->assertNull($otp);
    }

    public function test_wrong_otp_is_rejected_and_counted(): void
    {
        $user = $this->wali();
        $otp = null;
        $this->fakeGateway($otp);
        $this->postJson('/api/mobile/v1/auth/forgot-password/whatsapp', ['no_hp' => '081234567890'])->assertOk();

        $wrong = $otp === '000000' ? '111111' : '000000';
        $this->postJson('/api/mobile/v1/auth/reset-password/whatsapp', [
            'no_hp' => '081234567890',
            'otp' => $wrong,
            'password' => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertStatus(422)->assertJsonValidationErrors('otp');

        $this->assertSame(1, PasswordOtp::where('user_id', $user->id)->value('attempts'));
        $this->assertTrue(Hash::check('password-lama-1', $user->fresh()->password));
    }

    public function test_duplicate_phone_never_sends_otp(): void
    {
        $this->wali();
        $this->wali(['no_hp' => '6281234567890']);
        $otp = null;
        $this->fakeGateway($otp);

        $this->postJson('/api/mobile/v1/auth/forgot-password/whatsapp', ['no_hp' => '081234567890'])->assertOk();
        $this->assertNull($otp);
    }

    public function test_notification_topics_are_saved_per_user(): void
    {
        $user = $this->wali();
        $token = $user->createToken('t', ['notification.read', 'notification.write'])->plainTextToken;

        $this->withToken($token)->getJson('/api/mobile/v1/notification-preferences')
            ->assertOk()
            ->assertJsonPath('data.topics.akademik', true);

        $this->withToken($token)->putJson('/api/mobile/v1/notification-preferences', ['topics' => ['akademik' => false]])
            ->assertOk()
            ->assertJsonPath('data.topics.akademik', false)
            ->assertJsonPath('data.topics.pengumuman', true);

        $this->withToken($token)->putJson('/api/mobile/v1/notification-preferences', ['topics' => ['kehadiran' => false]])
            ->assertOk()->assertJsonPath('data.topics.akademik', false)->assertJsonPath('data.topics.kehadiran', false);
        $prefs = NotificationPreference::forUser($user);
        $this->assertFalse($prefs->allowsModule('academic'));
        $this->assertTrue($prefs->allowsModule('dormitory'));
        $this->assertTrue($prefs->allowsModule('system'));

        $this->withToken($token)->putJson('/api/mobile/v1/notification-preferences', ['topics' => ['akademik' => 'ya']])
            ->assertStatus(422);
    }
}
