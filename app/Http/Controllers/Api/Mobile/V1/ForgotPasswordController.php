<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Mail\PasswordChangedMail;
use App\Models\PasswordOtp;
use App\Models\User;
use App\Services\Notifications\WhatsAppGatewayService;
use App\Services\SecurityNotificationService;
use App\Services\SecurityPolicy;
use App\Support\TransaksiKunci;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class ForgotPasswordController extends Controller
{
    private const MAX_OTP_ATTEMPTS = 5;

    private const OTP_RESEND_SECONDS = 60;

    private const GENERIC_WA_MESSAGE = 'Jika nomor terdaftar, kode OTP akan dikirim lewat WhatsApp.';

    // ── POST /api/mobile/v1/auth/forgot-password ───────────────────────

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $key = 'mobile-password-reset:'.sha1(Str::lower($validated['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages([
                'email' => ['Terlalu banyak permintaan. Coba lagi beberapa menit lagi.'],
            ]);
        }

        RateLimiter::hit($key, 600);

        Password::sendResetLink(['email' => $validated['email']]);

        $user = User::where('email', $validated['email'])->first();

        if ($user) {
            app(SecurityNotificationService::class)->passwordForgot($user, $request);
        }

        // Respons sama untuk email terdaftar/tidak terdaftar.
        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, tautan reset password akan dikirim.',
        ]);
    }

    // ── POST /api/mobile/v1/auth/reset-password ────────────────────────

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'password' => ['required', 'confirmed', PasswordRule::min(SecurityPolicy::passwordMinLength())],
            'token' => 'required',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                    'locked_at' => null,
                ])->save();

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                if (method_exists($user, 'tokens')) {
                    $user->tokens()->delete();
                }

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            $user = User::where('email', $request->email)->first();

            if ($user) {
                try {
                    Mail::to($user->email)->send(new PasswordChangedMail(
                        $user->name,
                        now()->locale('id')->translatedFormat('d F Y H:i'),
                        $request->ip(),
                    ));
                } catch (\Throwable $e) {
                    Log::warning('Gagal mengirim notifikasi password berubah (mobile)', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                app(SecurityNotificationService::class)->passwordReset($user, $request);
            }

            return response()->json([
                'success' => true,
                'message' => 'Password berhasil direset. Silakan login dengan password baru.',
            ]);
        }

        throw ValidationException::withMessages([
            'email' => ['Token reset tidak valid atau sudah kadaluarsa.'],
        ]);
    }

    // ── POST /api/mobile/v1/auth/forgot-password/whatsapp ──────────────

    /**
     * Kirim OTP reset password ke WhatsApp akun. Respons selalu sama
     * (nomor terdaftar/tidak) agar tidak bisa dipakai menebak akun.
     */
    public function forgotPasswordWhatsApp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s\-]{8,20}$/'],
        ]);

        $gateway = app(WhatsAppGatewayService::class);
        $phone = $gateway->normalizePhone($validated['no_hp']);
        $this->throttle('mobile-wa-otp-request', (string) $phone, $request, 'no_hp');

        $user = $this->userByPhone($phone);
        $minutes = SecurityPolicy::otpExpiryMinutes();

        if ($user) {
            $existing = PasswordOtp::where('user_id', $user->id)->first();
            $recentlySent = $existing?->last_sent_at && $existing->last_sent_at->diffInSeconds(now()) < self::OTP_RESEND_SECONDS;

            if (! $recentlySent) {
                $otp = (string) random_int(100000, 999999);
                PasswordOtp::updateOrCreate(['user_id' => $user->id], [
                    'otp_hash' => Hash::make($otp),
                    'expires_at' => now()->addMinutes($minutes),
                    'attempts' => 0,
                    'used_at' => null,
                    'last_sent_at' => now(),
                ]);

                $sent = $gateway->send($user->no_hp, "Kode reset password ALIM Anda: *{$otp}*\n\nBerlaku {$minutes} menit. Jangan berikan kode ini kepada siapa pun, termasuk petugas sekolah.", [
                    'context' => 'mobile_password_otp',
                    'user_id' => $user->id,
                ]);

                if (! $sent) {
                    Log::warning('OTP reset WhatsApp gagal dikirim (mobile)', ['user_id' => $user->id]);
                }

                app(SecurityNotificationService::class)->passwordForgot($user, $request);
            }
        }

        return response()->json([
            'success' => true,
            'message' => self::GENERIC_WA_MESSAGE,
            'data' => ['expires_in_minutes' => $minutes, 'resend_after_seconds' => self::OTP_RESEND_SECONDS],
        ]);
    }

    // ── POST /api/mobile/v1/auth/reset-password/whatsapp ───────────────

    public function resetPasswordWhatsApp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'no_hp' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s\-]{8,20}$/'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', PasswordRule::min(SecurityPolicy::passwordMinLength())],
        ]);

        $phone = app(WhatsAppGatewayService::class)->normalizePhone($validated['no_hp']);
        $this->throttle('mobile-wa-otp-verify', (string) $phone, $request, 'otp');

        $invalid = fn () => ValidationException::withMessages([
            'otp' => ['Kode OTP salah atau sudah kedaluwarsa.'],
        ]);

        $user = $this->userByPhone($phone);
        $otpData = $user
            ? PasswordOtp::where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())->first()
            : null;

        if (! $user || ! $otpData) {
            throw $invalid();
        }

        if ($otpData->attempts >= self::MAX_OTP_ATTEMPTS) {
            throw ValidationException::withMessages([
                'otp' => ['Terlalu banyak percobaan. Minta kode OTP baru.'],
            ]);
        }

        if (! Hash::check($validated['otp'], $otpData->otp_hash)) {
            PasswordOtp::whereKey($otpData->getKey())
                ->where('otp_hash', $otpData->otp_hash)
                ->whereNull('used_at')
                ->where('attempts', '<', self::MAX_OTP_ATTEMPTS)
                ->increment('attempts');
            throw $invalid();
        }

        TransaksiKunci::jalankan(function () use ($user, $validated, $otpData, $invalid) {
            // Satu permintaan saja yang dapat memakai OTP, termasuk saat dikirim bersamaan.
            $claimed = PasswordOtp::whereKey($otpData->getKey())
                ->where('user_id', $user->id)
                ->where('otp_hash', $otpData->otp_hash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->where('attempts', '<', self::MAX_OTP_ATTEMPTS)
                ->update(['used_at' => now()]);

            if ($claimed !== 1) {
                throw $invalid();
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
                'failed_login_attempts' => 0,
                'locked_until' => null,
                'locked_at' => null,
            ])->save();

            PasswordOtp::where('user_id', $user->id)->delete();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            if (method_exists($user, 'tokens')) {
                $user->tokens()->delete();
            }

            event(new PasswordReset($user));
        });

        app(SecurityNotificationService::class)->passwordReset($user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil direset. Silakan login dengan password baru.',
        ]);
    }

    /** Satu akun aktif dengan nomor ini; null bila tidak ada atau ganda. */
    private function userByPhone(?string $phone): ?User
    {
        if (! $phone || strlen($phone) < 10) {
            return null;
        }

        $gateway = app(WhatsAppGatewayService::class);
        $matches = User::query()
            ->where('is_active', true)
            // Nomor tersimpan bisa memakai spasi/tanda hubung/plus → cocokkan digit saja.
            ->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(no_hp, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?",
                ['%'.substr($phone, -9)]
            )
            ->limit(10)
            ->get()
            ->filter(fn (User $user) => $gateway->normalizePhone($user->no_hp) === $phone);

        if ($matches->count() !== 1) {
            if ($matches->count() > 1) {
                Log::warning('OTP reset WhatsApp: nomor dipakai lebih dari satu akun', ['count' => $matches->count()]);
            }

            return null;
        }

        return $matches->first();
    }

    private function throttle(string $prefix, string $phone, Request $request, string $field): void
    {
        $keys = [$prefix.':'.sha1($phone.'|'.$request->ip()), $prefix.':'.sha1($phone)];

        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages([
                    $field => ['Terlalu banyak permintaan. Coba lagi beberapa menit lagi.'],
                ]);
            }
        }

        foreach ($keys as $key) {
            RateLimiter::hit($key, 900);
        }
    }
}
