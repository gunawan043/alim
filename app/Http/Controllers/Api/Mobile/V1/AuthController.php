<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\LoginWaliRequest;
use App\Http\Requests\Mobile\RegisterWaliRequest;
use App\Http\Services\WaliSantriService;
use App\Models\AuditLog;
use App\Models\DormitoryResident;
use App\Models\LoginActivity;
use App\Models\LoginOtp;
use App\Models\TwoFactorRecoveryCode;
use App\Models\User;
use App\Models\WaliSantri;
use App\Services\Auth\GoogleIdTokenException;
use App\Services\Auth\GoogleIdTokenVerifier;
use App\Services\LoginOtpNotifier;
use App\Services\MobileSessionIntrospector;
use App\Services\Security\LoginActivityLogger;
use App\Services\SecurityNotificationService;
use App\Services\SecurityPolicy;
use App\Services\SystemMailSettingsService;
use App\Services\TotpService;
use App\Support\TokenExpiration;
use App\Support\TokenName;
use App\Support\WaliMobileAccess;
use App\Support\TransaksiKunci;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private WaliSantriService $waliService;

    private MobileSessionIntrospector $sessions;

    public function __construct(WaliSantriService $waliService, MobileSessionIntrospector $sessions)
    {
        $this->waliService = $waliService;
        $this->sessions = $sessions;
    }

    // ── POST /api/mobile/v1/auth/register ────────────────────────────────────

    public function register(RegisterWaliRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'no_kk' => $data['no_kk'] ?? null,
            'nik_wali' => $data['nik_wali'] ?? null,
            'no_hp' => $data['no_hp'] ?? null,
            'hubungan' => $data['hubungan'] ?? 'wali',
            'is_wali' => true,
            'is_active' => true,
        ]);

        [$token, $payload] = $this->issueMobileToken(
            user: $user,
            channel: TokenName::CHANNEL_PASSWORD,
            request: $request,
            deviceFp: 'fp_register_'.substr((string) Str::uuid(), 0, 8),
        );

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil. Selamat datang!',
            'data' => [
                'user' => $this->formatUser($user),
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => $payload['expires_in'],
                'expires_at' => $payload['expires_at'],
                'abilities' => $payload['abilities'],
            ],
        ], 201);
    }

    // ── POST /api/mobile/v1/auth/login ───────────────────────────────────────

    public function login(LoginWaliRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');

        $user = User::where('email', $credentials['email'])->first();

        if ($user && $user->isLocked()) {
            app(LoginActivityLogger::class)->record('login_blocked', $request, $user, $credentials['email'], 'Akun masih terkunci', [
                'attempts' => $user->failed_login_attempts,
                'locked_until' => $user->locked_until?->toIso8601String(),
                'method' => 'mobile_password',
            ]);

            throw ValidationException::withMessages([
                'email' => ['Akun Anda terkunci sementara. Coba lagi nanti atau reset password.'],
            ]);
        }

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            if ($user) {
                $user->incrementFailedLoginAttempts();
            }

            app(LoginActivityLogger::class)->record('login_failed', $request, $user, $credentials['email'], 'Email atau password salah', [
                'attempts' => $user?->failed_login_attempts,
                'method' => 'mobile_password',
            ]);

            if ($user && ($user->isLocked() || $user->failed_login_attempts === SecurityPolicy::compromisedThreshold())) {
                app(SecurityNotificationService::class)->failedLogin(
                    $user,
                    $request,
                    $user->failed_login_attempts,
                    $user->isLocked(),
                    'Login mobile gagal berulang',
                );
            }

            throw ValidationException::withMessages([
                'email' => ['Email atau password yang Anda masukkan salah.'],
            ]);
        }

        if (! $user->is_active) {
            app(LoginActivityLogger::class)->record('login_failed', $request, $user, $credentials['email'], 'Akun tidak aktif', [
                'method' => 'mobile_password',
            ]);

            throw ValidationException::withMessages([
                'email' => ['Akun Anda tidak aktif. Silakan hubungi administrators.'],
            ]);
        }

        if (! WaliMobileAccess::canSignIn($user)) {
            app(LoginActivityLogger::class)->record('login_failed', $request, $user, $credentials['email'], 'Bukan akun wali santri', [
                'method' => 'mobile_password',
            ]);

            throw ValidationException::withMessages([
                'email' => ['Aplikasi mobile ini hanya untuk akun wali santri.'],
            ]);
        }

        $user->resetFailedLoginAttempts();

        if ($this->shouldUseMobileTwoFactor($user)) {
            return $this->startMobileTwoFactor($user, $request);
        }

        $user->last_login_at = now();
        $user->save();

        [$token, $payload] = $this->issueMobileToken(
            user: $user,
            channel: TokenName::CHANNEL_PASSWORD,
            request: $request,
            deviceFp: $this->fingerprintFromRequest($request),
        );

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'LOGIN_SUCCESS',
            'table_name' => 'users',
            'record_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        app(LoginActivityLogger::class)->record('login_success', $request, $user, $credentials['email'], 'Login mobile berhasil', [
            'method' => 'mobile_password',
        ]);

        app(SecurityNotificationService::class)->login($user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => $this->formatUser($user),
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => $payload['expires_in'],
                'expires_at' => $payload['expires_at'],
                'abilities' => $payload['abilities'],
            ],
        ]);
    }

    public function verifyMobileTwoFactor(Request $request): JsonResponse
    {
        $request->validate([
            'challenge_token' => 'required|string',
            'code' => 'nullable|digits:6',
            'totp_code' => 'nullable|digits:6',
            'recovery_code' => 'nullable|string|max:20',
        ]);

        if (! $request->filled('code') && ! $request->filled('totp_code') && ! $request->filled('recovery_code')) {
            throw ValidationException::withMessages([
                'code' => 'Kode verifikasi wajib dikirim.',
            ]);
        }

        $challenge = $this->decodeMobileChallenge((string) $request->input('challenge_token'));

        if (! $challenge) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Challenge 2FA tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $user = User::whereKey($challenge['user_id'])->where('is_active', true)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Akun tidak ditemukan atau tidak aktif.',
            ]);
        }

        if (! WaliMobileAccess::canSignIn($user)) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Aplikasi mobile ini hanya untuk akun wali santri.',
            ]);
        }

        $throttleKey = 'mobile-2fa:'.$user->id.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            throw ValidationException::withMessages([
                'code' => 'Terlalu banyak percobaan. Tunggu beberapa menit lalu coba lagi.',
            ]);
        }

        RateLimiter::hit($throttleKey, 300);

        if ($request->filled('totp_code')) {
            if (! $user->hasTotpEnabled() || ! TotpService::verify((string) $user->getTotpSecret(), (string) $request->input('totp_code'))) {
                throw ValidationException::withMessages([
                    'totp_code' => 'Kode authenticator tidak valid.',
                ]);
            }
        } elseif ($request->filled('recovery_code')) {
            if (! TwoFactorRecoveryCode::verifyFor($user, (string) $request->input('recovery_code'))) {
                throw ValidationException::withMessages([
                    'recovery_code' => 'Kode pemulihan tidak valid atau sudah digunakan.',
                ]);
            }
        } else {
            $record = LoginOtp::whereKey($challenge['otp_id'])
                ->where('user_id', $user->id)
                ->first();

            if (! $record || ! $record->isValid() || $record->attempts >= 5) {
                throw ValidationException::withMessages([
                    'code' => 'Kode OTP tidak ditemukan atau sudah kedaluwarsa.',
                ]);
            }

            if (! Hash::check((string) $request->input('code'), $record->otp_hash)) {
                LoginOtp::whereKey($record->getKey())->whereNull('used_at')->where('attempts', '<', 5)->increment('attempts');

                throw ValidationException::withMessages([
                    'code' => 'Kode OTP salah.',
                ]);
            }

            $claimed = LoginOtp::whereKey($record->getKey())
                ->where('user_id', $user->id)
                ->where('otp_hash', $record->otp_hash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->where('attempts', '<', 5)
                ->update(['used_at' => now()]);

            if ($claimed !== 1) {
                throw ValidationException::withMessages([
                    'code' => 'Kode OTP sudah digunakan atau kedaluwarsa.',
                ]);
            }
        }

        RateLimiter::clear($throttleKey);
        LoginOtp::where('user_id', $user->id)->delete();
        $user->last_login_at = now();
        $user->save();

        [$token, $payload] = $this->issueMobileToken(
            user: $user,
            channel: TokenName::CHANNEL_PASSWORD,
            request: $request,
            deviceFp: $this->fingerprintFromRequest($request),
        );

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'MOBILE_2FA_VERIFIED',
            'table_name' => 'login_otps',
            'record_id' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'LOGIN_SUCCESS',
            'table_name' => 'users',
            'record_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        app(LoginActivityLogger::class)->record('login_success', $request, $user, $user->email, 'Verifikasi 2FA mobile berhasil', [
            'method' => 'mobile_2fa',
        ]);

        app(SecurityNotificationService::class)->login($user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => $this->formatUser($user),
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => $payload['expires_in'],
                'expires_at' => $payload['expires_at'],
                'abilities' => $payload['abilities'],
            ],
        ]);
    }

    public function resendMobileTwoFactor(Request $request): JsonResponse
    {
        $request->validate(['challenge_token' => 'required|string']);

        $challenge = $this->decodeMobileChallenge((string) $request->input('challenge_token'));

        if (! $challenge) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Challenge 2FA tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $user = User::whereKey($challenge['user_id'])->where('is_active', true)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Akun tidak ditemukan atau tidak aktif.',
            ]);
        }

        $throttleKey = 'mobile-2fa-resend:'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            throw ValidationException::withMessages([
                'challenge_token' => 'Tunggu beberapa saat sebelum meminta kode baru.',
            ]);
        }

        RateLimiter::hit($throttleKey, 300);

        return $this->startMobileTwoFactor($user, $request);
    }

    private function startMobileTwoFactor(User $user, Request $request): JsonResponse
    {
        $expiryMinutes = SecurityPolicy::otpExpiryMinutes();
        $record = null;
        $channel = null;

        try {
            [$record, $otp] = LoginOtp::issue($user, $expiryMinutes);
            app(SystemMailSettingsService::class)->apply();
            $channel = app(LoginOtpNotifier::class)->send($user, $otp, $expiryMinutes)['channel'];
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim OTP login mobile', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        if ($channel === null) {
            $record?->delete();
            $record = null;

            $hasRecoveryCode = TwoFactorRecoveryCode::where('user_id', $user->id)
                ->whereNull('used_at')
                ->exists();

            if (! $user->hasTotpEnabled() && ! $hasRecoveryCode) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kode verifikasi tidak dapat dikirim saat ini. Silakan coba lagi.',
                ], 500);
            }
        }

        $challengeToken = Crypt::encryptString($user->id.'|'.($record?->id ?? '0'));
        $methods = [];

        if ($channel !== null) {
            $methods[] = $channel;
        }

        if ($user->hasTotpEnabled()) {
            $methods[] = 'totp';
        }

        if (TwoFactorRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->exists()) {
            $methods[] = 'recovery';
        }

        return response()->json([
            'success' => true,
            'message' => 'Verifikasi dua langkah diperlukan.',
            'two_factor_required' => true,
            'challenge_token' => $challengeToken,
            'methods' => $methods,
            'expires_in' => $expiryMinutes * 60,
            'data' => null,
        ]);
    }

    private function decodeMobileChallenge(string $token): ?array
    {
        try {
            $decoded = Crypt::decryptString($token);
            [$userId, $otpId] = array_pad(explode('|', $decoded, 2), 2, null);

            if (! $userId || ! $otpId) {
                return null;
            }

            return ['user_id' => $userId, 'otp_id' => $otpId];
        } catch (\Throwable) {
            return null;
        }
    }

    private function shouldUseMobileTwoFactor(User $user): bool
    {
        if (! SecurityPolicy::mobileTwoFactorEnabled() || ! $user->is_active || ! filled($user->email)) {
            return false;
        }

        if (SecurityPolicy::twoFactorScope() === 'super_admin') {
            return (method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin())
                || $user->hasRole('Super Admin');
        }

        return true;
    }

    // ── POST /api/mobile/v1/auth/google ───────────────────────────────────────

    public function google(Request $request, GoogleIdTokenVerifier $verifier): JsonResponse
    {
        $request->validate([
            'google_id' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'name' => 'required|string|min:2|max:255',
            'id_token' => 'required|string|max:4096',
        ]);

        if (! $verifier->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'Login Google belum tersedia. Silakan masuk dengan email dan kata sandi.',
            ], 503);
        }

        try {
            $google = $verifier->verify((string) $request->input('id_token'));
        } catch (GoogleIdTokenException $e) {
            app(LoginActivityLogger::class)->record('login_failed', $request, null, (string) $request->input('email'), 'Token Google mobile ditolak', [
                'method' => 'mobile_google',
            ]);

            throw ValidationException::withMessages([
                'id_token' => ['Login Google gagal diverifikasi. Silakan coba lagi.'],
            ]);
        }

        $user = User::where('google_id', $google['sub'])->first()
            ?? User::where('email', $google['email'])->first();

        if ($user && $user->google_id && $user->google_id !== $google['sub']) {
            throw ValidationException::withMessages([
                'email' => ['Email ini sudah terhubung dengan akun Google lain.'],
            ]);
        }

        $isNewUser = false;

        if ($user) {
            if (! $user->google_id) {
                $user->google_id = $google['sub'];
                $user->save();
            }
        } else {
            $isNewUser = true;
            $user = User::create([
                'name' => $google['name'] ?: $request->name,
                'email' => $google['email'],
                'google_id' => $google['sub'],
                'password' => Hash::make(bin2hex(random_bytes(16))),
                'is_wali' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }

        // Akun nonaktif (mis. sedang dalam masa tenggang hapus akun) tidak boleh masuk.
        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda tidak aktif. Silakan hubungi administrators.'],
            ]);
        }

        if (! WaliMobileAccess::canSignIn($user)) {
            throw ValidationException::withMessages([
                'email' => ['Aplikasi mobile ini hanya untuk akun wali santri.'],
            ]);
        }

        if ($this->shouldUseMobileTwoFactor($user)) {
            return $this->startMobileTwoFactor($user, $request);
        }

        [$token, $payload] = $this->issueMobileToken(
            user: $user,
            channel: TokenName::CHANNEL_GOOGLE,
            request: $request,
            deviceFp: $this->fingerprintFromRequest($request),
        );

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'LOGIN_SUCCESS',
            'table_name' => 'users',
            'record_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        app(LoginActivityLogger::class)->record('login_success', $request, $user, $user->email, 'Login mobile Google berhasil', [
            'method' => 'mobile_google',
        ]);

        app(SecurityNotificationService::class)->login($user, $request);

        return response()->json([
            'success' => true,
            'message' => $user->wasRecentlyCreated || $isNewUser
                ? 'Akun dibuat dengan Google.'
                : 'Login Google berhasil.',
            'data' => [
                'user' => $this->formatUser($user),
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => $payload['expires_in'],
                'expires_at' => $payload['expires_at'],
                'abilities' => $payload['abilities'],
                'is_new_user' => $isNewUser,
            ],
        ]);
    }

    // ── POST /api/mobile/v1/auth/logout ──────────────────────────────────────

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token !== null) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    // ── POST /api/mobile/v1/auth/logout-all ──────────────────────────────────

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->failResponse('Tidak terautentikasi.', 401);
        }

        $deleted = $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Semua sesi perangkat berhasil dicabut.',
            'data' => ['revoked' => (int) $deleted],
        ]);
    }

    // ── GET /api/mobile/v1/auth/sessions ─────────────────────────────────────

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->failResponse('Tidak terautentikasi.', 401);
        }

        $rows = $this->sessions->listForUser($user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Daftar sesi berhasil diambil.',
            'data' => ['sessions' => $rows, 'revision' => $this->sessions->revision($rows)],
        ])->header('Cache-Control', 'private, no-store');
    }

    // ── PATCH /api/mobile/v1/auth/sessions/current ───────────────────────────

    public function updateCurrentSession(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->failResponse('Tidak terautentikasi.', 401);
        }

        $current = $user->currentAccessToken();

        if (! $current instanceof PersonalAccessToken) {
            return $this->failResponse('Sesi saat ini tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'device_label' => 'required|string|min:1|max:80',
        ]);

        $current->device_label = $validated['device_label'];
        $current->save();

        return response()->json([
            'success' => true,
            'message' => 'Label perangkat berhasil diperbarui.',
            'data' => [
                'session' => $this->sessions->describe($current, $request),
            ],
        ]);
    }

    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $request->user();
        $current = $user?->currentAccessToken();
        if (! $current instanceof PersonalAccessToken) {
            return $this->failResponse('Sesi perangkat ini tidak ditemukan.', 401);
        }

        $deleted = TransaksiKunci::jalankan(function () use ($user, $current, $sessionId, $request) {
            $deleted = $user->tokens()->whereKey($sessionId)
                ->where('id', '!=', $current->getKey())->delete();
            if ($deleted === 1) {
                AuditLog::create([
                    'user_id' => $user->getKey(),
                    'action' => 'MOBILE_SESSION_REVOKED',
                    'table_name' => 'personal_access_tokens',
                    'record_id' => $sessionId,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            return $deleted;
        });

        if ($deleted !== 1) {
            return $this->failResponse('Sesi tidak tersedia.', 404);
        }

        return response()->json(['success' => true, 'data' => ['revoked' => 1]]);
    }

    public function revokeVerified(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user?->currentAccessToken();
        if (! $current instanceof PersonalAccessToken) {
            return $this->failResponse('Sesi tidak ditemukan.', 401);
        }

        $input = $request->validate([
            'revision' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/'],
            'target' => ['required', 'string', function ($attribute, $value, $fail) {
                if ($value !== 'others' && ! Str::isUuid($value)) {
                    $fail('Target sesi tidak valid.');
                }
            }],
        ]);

        return TransaksiKunci::jalankan(function () use ($user, $current, $request, $input) {
            $rows = $this->sessions->listForUser($user, $request, lock: true);
            $active = collect($rows)->firstWhere('current_device', true);
            if (! $active || $active['id'] !== (string) $current->getKey()) {
                return $this->failResponse('Sesi telah berakhir.', 401);
            }

            $targets = collect($rows)->filter(fn ($row) => $row['can_revoke']
                && ($input['target'] === 'others' || $row['id'] === $input['target']))->pluck('id');
            if ($targets->isEmpty() || $this->sessions->revision($rows) !== $input['revision']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Daftar sesi berubah. Periksa kembali perangkat Anda.',
                    'errors' => ['code' => 'SESSION_LIST_CHANGED'],
                ], 409);
            }

            $deleted = $user->tokens()->whereKey($targets->all())
                ->where('id', '!=', $current->getKey())->delete();
            if ($deleted !== $targets->count()) {
                throw new \RuntimeException('Jumlah sesi yang dicabut tidak sesuai.');
            }

            foreach ($targets as $id) {
                AuditLog::create([
                    'user_id' => $user->getKey(),
                    'action' => 'MOBILE_SESSION_REVOKED',
                    'table_name' => 'personal_access_tokens',
                    'record_id' => $id,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            return response()->json(['success' => true, 'data' => ['revoked' => $deleted]]);
        });
    }

    // ── DELETE /api/mobile/v1/auth/sessions/others ───────────────────────────

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return $this->failResponse('Tidak terautentikasi.', 401);
        }

        $current = $user->currentAccessToken();
        if (! $current instanceof PersonalAccessToken) {
            return $this->failResponse('Sesi perangkat ini tidak ditemukan.', 401);
        }

        $deleted = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $user->getKey())
            ->where('id', '!=', $current->getKey())
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Semua sesi lain berhasil dicabut.',
            'data' => ['revoked' => (int) $deleted],
        ]);
    }

    // ── GET /api/mobile/v1/auth/me ───────────────────────────────────────────

    public function mobileHistory(Request $request): JsonResponse
    {
        $rows = LoginActivity::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('event', ['login_success', 'login_blocked', 'password_reset_completed'])
            ->where('created_at', '>=', now()->subDays(30))
            ->latest('created_at')->limit(10)->get()
            ->map(fn ($row) => ['event' => $row->event, 'at' => $row->created_at->toIso8601String(),
                'device' => $row->device]);

        return response()->json(['success' => true, 'data' => ['events' => $rows]])->header('Cache-Control', 'private, no-store');
    }

    private function archivedStudents($user)
    {
        return WaliSantri::query()->where('user_id', $user->id)->active()
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('school_context')
                ->whereColumn('students.school_id', 'wali_santri.school_id')
                ->where(fn ($q) => $q->where('status', '!=', 'active')->orWhereNotNull('exit_date')))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('school_context')
                ->select(['id', 'school_id', 'name', 'status', 'exit_date', 'graduation_date'])])
            ->get()->filter(fn ($link) => $link->student && $link->student->school_id === $link->school_id)
            ->unique('student_id')->map(function ($link) {
                $s = $link->student;
                $date = $s->exit_date ?? $s->graduation_date;
                $status = match ($s->status) {
                    'graduate' => 'graduated',
                    'transfer', 'transfer_out' => 'transferred',
                    'dropped', 'inactive' => 'inactive',
                    default => 'review',
                };
                if ($date?->isAfter(today())) {
                    $status = 'review';
                }

                return ['name' => $s->name, 'status' => $status,
                    'effective_on' => $status === 'review' ? null : $date?->toDateString()];
            })->values();
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        $links = WaliSantri::with(['student', 'student.school'])
            ->where('user_id', $user->id)
            ->operational()
            ->get()
            ->filter(fn ($link) => $link->student !== null);
        // Santri mondok = punya penempatan asrama aktif, atau tercatat boarding/asrama.
        $residentIds = DormitoryResident::whereIn('student_id', $links->pluck('student_id'))
            ->where('is_active', true)
            ->pluck('student_id')
            ->flip();

        $students = $links
            ->map(fn ($link) => [
                'id' => $link->student->id,
                'name' => $link->student->name,
                'nik' => $link->student->nik,
                'role' => $link->role,
                'is_primary' => $link->is_primary,
                'school' => $link->student->school?->name,
                // L/P — aplikasi memakai ini untuk tema & maskot santri.
                'gender' => in_array($link->student->gender, ['L', 'P'], true) ? $link->student->gender : null,
                // Menu perizinan asrama hanya untuk santri mondok.
                'is_boarding' => $residentIds->has($link->student->id)
                    || $link->student->boarding_status === 'boarding'
                    || $link->student->residence_type === 'asrama',
            ]);

        $schools = $this->schoolsFor($user);
        $activeSchoolId = $request->attributes->get('schoolContextId');
        $linkSummary = $this->linkSummaryFor($user, $students->count());
        $archive = $this->archivedStudents($user);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->formatUser($user),
                'students' => $students->values(),
                'archived_students' => $archive,
                'schools' => $schools,
                'active_school_id' => $activeSchoolId,
                'requires_school_selection' => count($schools) > 0 && $activeSchoolId === null,
                'link_summary' => $linkSummary,
                // Tanpa tautan santri aktif (wali baru atau GTK yang juga orang
                // tua) wajib menghubungkan anak dulu sebelum masuk Beranda.
                'requires_child_link' => $archive->isEmpty() && $linkSummary['active'] === 0,
            ],
        ]);
    }

    /**
     * Ringkasan tautan wali–santri untuk gerbang "hubungkan anak" di aplikasi.
     *
     * @return array{active: int, pending: int}
     */
    private function linkSummaryFor(User $user, int $activeWithStudent): array
    {
        return [
            'active' => $activeWithStudent,
            'pending' => WaliSantri::where('user_id', $user->id)->pending()->count(),
        ];
    }

    // ── PUT /api/mobile/v1/auth/me ───────────────────────────────────────────

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|string|min:2|max:100',
            'no_kk' => 'sometimes|nullable|string|size:16|regex:/^\d{16}$/',
            'nik_wali' => 'sometimes|nullable|string|size:16|regex:/^\d{16}$/',
            'no_hp' => 'sometimes|nullable|string|min:10|max:20',
            'hubungan' => 'sometimes|nullable|in:ayah,ibu,kakek,nenek,wali,lainnya',
        ]);

        $user->fill($validated);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'data' => ['user' => $this->formatUser($user)],
        ]);
    }

    // ── Token issuance ───────────────────────────────────────────────────────

    /**
     * Issue a Sanctum personal access token for the mobile surface.
     *
     * Returns [plainTextToken, payload] where payload exposes
     *   - expires_in (seconds, never hardcoded — sourced via TokenExpiration)
     *   - expires_at (ISO-8601 string or null)
     *   - abilities (list<string>)
     *
     * Backward compatibility: legacy clients still receive
     * "access_token" + "token_type" + "expires_in" in the same positions.
     */
    private function issueMobileToken(
        User $user,
        string $channel,
        ?Request $request,
        string $deviceFp,
    ): array {
        $platform = TokenName::platformFromRequest($request);

        $tokenName = TokenName::mobile(
            clientKind: 'user',
            channel: $channel,
            platform: $platform,
            deviceFp: $deviceFp,
        );

        // Aplikasi mobile = surface wali: token hanya berhak wali. Peran staf
        // (admin `*`, guru/musyrif tulis) tidak ikut, termasuk untuk GTK yang
        // juga wali atau yang baru akan menghubungkan anaknya.
        $abilities = WaliMobileAccess::waliAbilities();

        $expiresAt = TokenExpiration::mobileDefaultExpiresAt();

        /** @var NewAccessToken $new */
        $new = $user->createToken(
            name: $tokenName,
            abilities: $abilities,
            expiresAt: $expiresAt,
        );

        $accessToken = $new->accessToken;

        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->device_label = $this->buildDeviceLabel($platform, $request);
            $accessToken->ip_last = $this->clientIp($request);
            $accessToken->fingerprint = $deviceFp;
            $accessToken->save();
        }

        $minutes = TokenExpiration::mobileDefaultMinutes();

        $expiresIn = $minutes === null ? null : $minutes * 60;

        return [
            $new->plainTextToken,
            [
                'expires_in' => $expiresIn,
                'expires_at' => optional($expiresAt)->toIso8601String(),
                'abilities' => $abilities,
            ],
        ];
    }

    /**
     * Best-effort short device fingerprint. Never trusts the client.
     */
    private function fingerprintFromRequest(Request $request): string
    {
        $candidates = [
            $request->header('X-Device-Id'),
            $request->header('X-Install-Id'),
            $request->input('device_id'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && $value !== '') {
                $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $value) ?? '';
                if ($clean !== '') {
                    return 'fp_'.substr($clean, 0, 24);
                }
            }
        }

        return 'fp_ip_'.substr(md5((string) $request->ip()), 0, 12);
    }

    // ── User formatting ──────────────────────────────────────────────────────

    /**
     * Sekolah yang dapat dipilih wali pada aplikasi mobile.
     *
     * @return array<int, array{id: string, name: string, school_code: ?string, is_active: bool, students_count: int}>
     */
    private function schoolsFor(User $user): array
    {
        return WaliSantri::with(['school:id,name,school_code,is_active'])
            ->where('user_id', $user->id)
            ->operational()
            ->whereNotNull('school_id')
            ->get()
            ->groupBy('school_id')
            ->map(function ($links, string $schoolId) {
                $school = $links->first()?->school;

                return [
                    'id' => $schoolId,
                    'name' => $school?->name ?? 'Satuan Pendidikan',
                    'school_code' => $school?->school_code,
                    'is_active' => (bool) ($school?->is_active ?? true),
                    'students_count' => $links->count(),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }

    private function primaryRole(User $user): string
    {
        if ($user->is_wali) {
            return 'wali';
        }

        try {
            $roles = $user->effectiveRoles();
        } catch (\Throwable) {
            $roles = [];
        }

        if (in_array('super admin', $roles, true) || in_array('super-admin', $roles, true)) {
            return 'admin';
        }

        return 'guru';
    }

    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            // Peran efektif (aditif): 'wali' untuk akun wali santri,
            // 'guru' untuk staf pengajar, 'admin' untuk admin sistem.
            'role' => $this->primaryRole($user),
            // Surface mobile khusus wali; tidak ada fitur pemindai LJK.
            'capabilities' => [],
            'no_kk' => $user->no_kk ? WaliSantri::maskNoKk($user->no_kk) : null,
            'nik_wali' => $user->nik_wali ? substr($user->nik_wali, 0, 6).'••••••••'.substr($user->nik_wali, -2) : null,
            'no_hp' => $user->no_hp,
            'hubungan' => $user->hubungan,
            'is_wali' => $user->is_wali,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'created_at' => $user->created_at->toIso8601String(),
        ];
    }

    // ── Sprint 2 helpers ─────────────────────────────────────────────────────

    private function buildDeviceLabel(string $platform, ?Request $request): string
    {
        $ua = $request?->userAgent() ?? 'unknown';

        $clean = preg_replace('/[^a-zA-Z0-9 .()\-_]/', ' ', $ua) ?? '';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');

        if ($clean === '') {
            $clean = 'unknown';
        }

        $label = $platform.' / '.substr($clean, 0, 60);

        return substr($label, 0, 80);
    }

    private function clientIp(?Request $request): ?string
    {
        if ($request === null) {
            return null;
        }

        $ip = $request->ip();

        return is_string($ip) && $ip !== '' ? substr($ip, 0, 45) : null;
    }

    private function failResponse(string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => null,
        ], $status);
    }
}
