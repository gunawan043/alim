<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SeoController;
use App\Mail\AccountCompromisedMail;
use App\Mail\AccountLockedMail;
use App\Mail\IpBlockedMail;
use App\Models\AuditLog;
use App\Models\Dormitory;
use App\Models\FailedLoginAttempt;
use App\Models\GtkAdditionalTask;
use App\Models\LoginOtp;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\StudentOperatorAssignment;
use App\Models\TwoFactorRecoveryCode;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Services\LoginOtpNotifier;
use App\Services\Security\LoginActivityLogger;
use App\Services\SecurityNotificationService;
use App\Services\SecurityPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class LoginController extends Controller
{
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * Tampilkan halaman masuk. Agen yang mengirim Accept: text/markdown
     * menerima representasi Markdown (hemat token) alih-alih HTML.
     */
    public function showLogin(Request $request)
    {
        if (str_contains(strtolower((string) $request->header('Accept')), 'text/markdown')) {
            return app(SeoController::class)->homeMarkdown();
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'identity' => 'required|string|min:3',
            'password' => 'required|string',
        ]);

        $identity = trim($request->identity);
        $ip = $request->ip();

        $user = User::where('email', strtolower($identity))
            ->orWhereHas('employment', fn ($q) => $q->whereRaw("REPLACE(nupy, '-', '') = REPLACE(?, '-', '')", [$identity]))
            ->orWhere(function ($query) use ($identity) {
                $query->where('username', $identity)->whereHas('studentProfile');
            })
            ->first();

        $email = $user ? $user->email : null;
        $userFound = (bool) $user;

        if ($userFound) {
            $user = User::where('email', $email)->first();
            if ($user->isLocked()) {
                $seconds = now()->diffInSeconds($user->locked_until, false);

                app(LoginActivityLogger::class)->record('login_blocked', $request, $user, $identity, 'Akun masih terkunci', [
                    'attempts' => $user->failed_login_attempts,
                    'locked_until' => $user->locked_until?->toIso8601String(),
                ]);

                return $this->showLoginWithError(
                    $request,
                    'Akun terkunci. Hubungi Super Admin untuk membuka akun.',
                    max(0, $seconds),
                    'account_locked'
                );
            }
        }

        if (! $user) {
            Log::warning('Login failed: user not found', ['identity' => $identity, 'ip' => $ip]);
            app(LoginActivityLogger::class)->record('login_failed', $request, null, $identity, 'Email atau NUPY tidak ditemukan');
            $this->trackIpAttempt($ip, null, $identity);

            return $this->showLoginWithError($request, 'Email atau NUPY tidak ditemukan.');
        }

        $remember = $request->filled('remember');
        $requiresTwoFactor = $this->shouldUseTwoFactor($user);

        if (Auth::attempt(
            ['email' => $user->email, 'password' => $request->password],
            $remember && ! $requiresTwoFactor,
        )) {
            $user = Auth::user();

            $user->resetFailedLoginAttempts();
            FailedLoginAttempt::forIp($ip)->update(['attempts' => 0]);

            if ($requiresTwoFactor) {
                return $this->startTwoFactorChallenge($user, $request, $remember);
            }

            $request->session()->regenerate();

            if ($user->roles->isNotEmpty()) {
                $request->session()->put('active_role_id', $user->roles->first()->id);
            }

            Log::info('Login successful', ['user_id' => Auth::id()]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'LOGIN_SUCCESS',
                'table_name' => 'users',
                'record_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            app(LoginActivityLogger::class)->record('login_success', $request, $user, $identity, 'Password valid', [
                'method' => 'password',
            ]);

            app(SecurityNotificationService::class)->login($user, $request);

            return $this->redirectBasedOnRole($user);
        }

        Log::warning('Login failed', ['identity' => $identity, 'ip' => $ip]);

        $user->passwordOtps()->latest()->delete();

        if ($user->failed_login_attempts + 1 == SecurityPolicy::compromisedThreshold()) {
            $this->sendMailSafely($user->email, new AccountCompromisedMail(
                $user->name, $user->email, $user->failed_login_attempts + 1, $ip
            ), true);
            Log::warning('Account compromised threshold reached', [
                'user_id' => $user->id, 'identity' => $identity, 'ip' => $ip,
                'attempts' => $user->failed_login_attempts + 1,
            ]);

            if (SecurityPolicy::compromisedThreshold() < SecurityPolicy::maxLoginAttempts()) {
                app(SecurityNotificationService::class)->failedLogin(
                    $user,
                    $request,
                    $user->failed_login_attempts + 1,
                    false,
                    'Ambang peringatan percobaan login',
                );
            }
        }

        $user->incrementFailedLoginAttempts();
        $this->trackIpAttempt($ip, $user->failed_login_attempts, $identity);

        app(LoginActivityLogger::class)->record('login_failed', $request, $user, $identity, 'Password salah', [
            'attempts' => $user->failed_login_attempts,
        ]);

        if ($user->isLocked()) {
            app(LoginActivityLogger::class)->record('account_locked', $request, $user, $identity, 'Batas percobaan login tercapai', [
                'attempts' => $user->failed_login_attempts,
                'locked_until' => $user->locked_until?->toIso8601String(),
            ]);
        }

        if ($user->failed_login_attempts >= SecurityPolicy::maxLoginAttempts()) {
            $this->sendMailSafely($user->email, new AccountLockedMail(
                $user->name, $user->email, $user->failed_login_attempts, $ip
            ));

            $superAdminIds = usersHavingPermission('general_admin.administrable');
            $superAdmins = User::whereIn('id', $superAdminIds)->pluck('email')->all();
            $this->sendMailSafely($superAdmins, new AccountLockedMail(
                $user->name, $user->email, $user->failed_login_attempts, $ip
            ));

            Log::critical('Account locked due to failed login attempts', [
                'user_id' => $user->id, 'identity' => $identity, 'ip' => $ip,
                'attempts' => $user->failed_login_attempts,
            ]);

            app(SecurityNotificationService::class)->failedLogin(
                $user,
                $request,
                $user->failed_login_attempts,
                true,
                'Batas maksimum percobaan login tercapai',
            );

            return $this->showLoginWithError(
                $request,
                'Akun terkunci karena terlalu banyak percobaan login gagal. Super Admin telah diberitahu.',
                0,
                'account_locked'
            );
        }

        return $this->showLoginWithError($request, 'Email atau NUPY salah.');
    }

    private function trackIpAttempt(string $ip, ?int $userAttempts, string $email): void
    {
        $record = FailedLoginAttempt::forIp($ip)->active()->first();

        if ($record) {
            $record->recordAttempt($userAttempts !== null && $userAttempts > 0);
        } else {
            $record = FailedLoginAttempt::create([
                'ip_address' => $ip, 'email' => $email,
                'attempts' => 0, 'last_attempt_at' => now(),
            ]);
            $record->recordAttempt(false);
        }

        if ($record->isLockedByIp()) {
            if ($record->attempts === SecurityPolicy::maxLoginAttempts()) {
                app(LoginActivityLogger::class)->record('ip_blocked', request(), null, $email, 'Batas percobaan login per IP tercapai', [
                    'attempts' => $record->attempts,
                    'locked_until' => $record->locked_until?->toIso8601String(),
                ]);

                app(SecurityNotificationService::class)->ipBlocked($ip, request(), $record->attempts);
            }

            $superAdminIds = usersHavingPermission('general_admin.administrable');
            $superAdmins = User::whereIn('id', $superAdminIds)->pluck('email');
            $this->sendMailSafely($superAdmins->all(), new IpBlockedMail(
                $ip, $record->locked_until->diffForHumans(), $record->attempts
            ), true);

            Log::warning('IP blocked due to failed login attempts', [
                'ip' => $ip, 'email' => $email,
                'attempts' => $record->attempts, 'locked_until' => $record->locked_until,
            ]);
        }
    }

    /**
     * Kirim email hanya jika ada penerima valid. Login tidak boleh 500
     * hanya karena daftar penerima kosong atau email kosong.
     */
    private function sendMailSafely(mixed $recipients, mixed $mailable, bool $queue = false): bool
    {
        $emails = collect(is_array($recipients) ? $recipients : [$recipients])
            ->filter(fn ($email) => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();

        if ($emails === []) {
            Log::warning('Email login tidak dikirim: penerima kosong/tidak valid.', [
                'mailable' => is_object($mailable) ? $mailable::class : gettype($mailable),
            ]);

            return false;
        }

        try {
            $pending = Mail::to($emails);
            $queue ? $pending->queue($mailable) : $pending->send($mailable);

            return true;
        } catch (\Throwable $e) {
            Log::error('Email login gagal dikirim.', [
                'recipients' => $emails,
                'mailable' => is_object($mailable) ? $mailable::class : gettype($mailable),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function showLoginWithError(
        Request $request, string $message, int $seconds = 0, string $errorType = 'login_failed'
    ): mixed {
        return redirect('/login')
            ->withErrors([$errorType => $message])
            ->withInput(['identity' => $request->identity])
            ->with([
                'lockout' => $seconds > 0 ? true : null,
                'seconds' => $seconds,
            ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            app(LoginActivityLogger::class)->record('logout', $request, $user, $user->email, 'Logout manual');

            WebPushSubscription::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function shouldUseTwoFactor(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Pengguna yang sudah memasang authenticator selalu memakai 2FA,
        // bahkan sebelum kebijakan global diaktifkan. Ini memungkinkan
        // rollout aman tanpa menunggu email/WhatsApp yang tidak stabil.
        if ($user->hasTotpEnabled()) {
            return true;
        }

        if ((string) setting('security_2fa_enabled', '0') !== '1'
            || ! filled($user->email)) {
            return false;
        }

        if (SecurityPolicy::twoFactorScope() === 'super_admin') {
            return (method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin())
                || $user->hasRole('Super Admin');
        }

        return true;
    }

    private function startTwoFactorChallenge(User $user, Request $request, bool $remember): RedirectResponse
    {
        // Authenticator adalah kanal utama bila sudah terpasang; jangan
        // menunggu pengiriman email/WhatsApp yang bisa gagal.
        if ($user->hasTotpEnabled()) {
            Auth::logout();
            LoginOtp::where('user_id', $user->id)->delete();
            $request->session()->regenerate();
            $request->session()->put([
                '2fa_user_id' => $user->id,
                '2fa_remember' => $remember,
                '2fa_started_at' => now()->timestamp,
                '2fa_otp_channel' => 'totp',
            ]);

            return redirect()->route('two-factor.challenge')
                ->with('status', 'Masukkan kode 6 digit dari aplikasi authenticator Anda.');
        }

        $expiryMinutes = SecurityPolicy::otpExpiryMinutes();
        $record = null;
        $channel = null;

        try {
            [$record, $otp] = LoginOtp::issue($user, $expiryMinutes);
            $delivery = app(LoginOtpNotifier::class)->send($user, $otp, $expiryMinutes);
            $channel = $delivery['channel'];

            if ($channel === null) {
                throw new \RuntimeException('Kode OTP tidak dapat dikirim lewat email maupun WhatsApp.');
            }
        } catch (\Throwable $e) {
            app(LoginActivityLogger::class)->record('otp_failed', $request, $user, $user->email, 'Gagal mengirim OTP login', [
                'error' => $e->getMessage(),
            ]);

            $record?->delete();

            $hasRecoveryCode = TwoFactorRecoveryCode::where('user_id', $user->id)
                ->whereNull('used_at')
                ->exists();

            if (! $user->hasTotpEnabled() && ! $hasRecoveryCode) {
                Auth::logout();

                Log::error('Gagal mengirim OTP 2FA', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return redirect()->route('login')
                    ->withErrors(['identity' => 'Kode verifikasi tidak dapat dikirim saat ini. Silakan coba lagi.']);
            }

            Log::warning('OTP email 2FA gagal, pengguna memakai authenticator', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        Auth::logout();
        $request->session()->regenerate();
        $request->session()->put([
            '2fa_user_id' => $user->id,
            '2fa_remember' => $remember,
            '2fa_started_at' => now()->timestamp,
            '2fa_otp_channel' => $channel,
        ]);

        return redirect()->route('two-factor.challenge')
            ->with('status', $channel === 'whatsapp'
                ? 'Kode verifikasi telah dikirim melalui WhatsApp.'
                : 'Kode verifikasi telah dikirim ke email Anda.');
    }

    public function redirectBasedOnRole($user): RedirectResponse
    {
        if (method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin()) {
            return redirect()->route('system.dashboard');
        }

        if ($user->hasRole('Super Admin')) {
            return redirect()->route('system.dashboard');
        }

        $roles = $user->getRoleNames();

        if ($roles->contains('Operator Perpustakaan Santri')) {
            return redirect()->route('user.perpustakaan.index', ['userId' => $user->id]);
        }

        if ($roles->contains('Operator Asrama Santri')) {
            $assignment = StudentOperatorAssignment::where('user_id', $user->id)
                ->where('operator_type', 'asrama')->where('is_active', true)->first();
            if ($assignment?->dormitory_id) {
                return redirect()->route('user.asrama.visits.index', ['userId' => $user->id, 'asramaUuid' => $assignment->dormitory_id]);
            }

            return redirect()->route('root');
        }

        if ($roles->contains(fn ($name) => stripos($name, 'applicant') !== false)) {
            return redirect()->away(config('app.recruitment_url', 'https://recruitment.abuhurairah.id'))
                ->with('info', 'Anda akan diarahkan ke portal recruitment.');
        }

        if ($roles->isEmpty()) {
            return redirect()->route('auth.validator')
                ->with('warning', 'Akun Anda belum memiliki role. Silakan diverifikasi.');
        }

        if ($roles->contains('Wali Santri')) {
            Auth::logout();

            return redirect('/access-denied')
                ->with('error', 'Akun ini adalah Wali Santri dan tidak memiliki akses ke website ini.');
        }

        $userId = $user->id;

        $isAsramaHead = Dormitory::where('head_id', $user->id)->where('is_active', true)->exists();
        $isSchoolHead = School::where('principal_user_id', $user->id)->where('is_active', true)->exists();

        if ($isAsramaHead && $isSchoolHead) {
            return redirect()->route('user.dashboard.choose', ['userId' => $userId]);
        }

        $jabatanLower = strtolower(trim((string) ($user->employment?->jabatan ?? '')));
        $roleName = strtolower(trim((string) $roles->first()));

        // Bendahara Sekolah adalah tugas tambahan Satuan Pendidikan.
        $hasBendaharaTask = GtkAdditionalTask::query()
            ->where('user_id', $user->id)
            ->where('nama_tugas', 'Bendahara Sekolah')
            ->where(function ($query) {
                $query->whereNull('tst')->orWhereDate('tst', '>=', today());
            })
            ->exists();

        if ($hasBendaharaTask) {
            return redirect()->route('user.dashboard.bendahara', ['userId' => $user->id]);
        }

        $jabatanMap = [
            'kepala satuan pendidikan' => 'user.dashboard.kepala-satuan-pendidikan',
            'wakil kepala satuan' => 'user.dashboard.wakil-kepala',
            'wakasek' => 'user.dashboard.wakil-kepala',
            'kepala tata usaha' => 'user.dashboard.ka-tata-usaha',
            'kepala tu sekolah' => 'user.dashboard.ka-tata-usaha',
            'staf tata usaha' => 'user.dashboard.staf-tata-usaha',
            'tata usaha' => 'user.dashboard.staf-tata-usaha',
            'tu sekolah' => 'user.dashboard.staf-tata-usaha',
            'bendahara sekolah' => 'user.dashboard.bendahara',
            'bendahara penerimaan' => 'user.dashboard.keuangan',
            'bendahara pengeluaran' => 'user.dashboard.keuangan',
            'kasir spp' => 'user.dashboard.keuangan',
            'guru umum' => 'user.dashboard.guru',
            'guru agama' => 'user.dashboard.guru',
            'guru hadits' => 'user.dashboard.guru',
            'guru bahasa arab' => 'user.dashboard.guru',
            'guru tahfidz' => 'user.dashboard.guru',
            'guru kelas' => 'user.dashboard.guru',
            'guru' => 'user.dashboard.guru',
            'musrif' => 'user.dashboard.asrama',
            'musrifah' => 'user.dashboard.asrama',
            'musyrif' => 'user.dashboard.asrama',
            'musyrifah' => 'user.dashboard.asrama',
            'kepala asrama' => 'user.dashboard.asrama',
            'wakil kepala asrama' => 'user.dashboard.asrama',
            'tata usaha asrama' => 'user.dashboard.asrama',
            'tu asrama' => 'user.dashboard.asrama',
            'staf perizinan' => 'user.dashboard.asrama',
            'kepala uks' => 'user.uks.dashboard',
            'staf uks putra' => 'user.uks.dashboard',
            'staf uks putri' => 'user.uks.dashboard',
            'mudir' => 'user.dashboard.pimpinan',
            'pengasuh pesantren' => 'user.dashboard.pimpinan',
            'wadir 1' => 'user.dashboard.pimpinan',
            'wadir 2' => 'user.dashboard.pimpinan',
            'kepala departemen tahfidz' => 'user.dashboard.tahfidz',
            'wakil kepala departemen tahfidz' => 'user.dashboard.tahfidz',
            'tata usaha departemen tahfidz' => 'user.dashboard.tahfidz',
            'tu departemen tahfidz' => 'user.dashboard.tahfidz',
            'staf tu departemen tahfidz' => 'user.dashboard.tahfidz',
            'kepala departemen bahasa' => 'user.dashboard',
            'wakil kepala departemen bahasa' => 'user.dashboard',
            'koordinator perpustakaan' => 'user.dashboard',
            'kepala perpustakaan' => 'user.dashboard',
            'pustakawan' => 'user.dashboard',
            'staf perpustakaan' => 'user.dashboard',
            'kepala satuan keamanan' => 'user.dashboard',
            'koordinator satuan keamanan' => 'user.dashboard',
            'anggota satuan keamanan' => 'user.dashboard',
            'petugas keamanan' => 'user.dashboard',
            'kepala humas & personalia' => 'user.dashboard.personalia',
            'wakil kepala humas & personalia' => 'user.dashboard.personalia',
            'kepala humas' => 'user.dashboard.personalia',
            'kepala personalia' => 'user.dashboard.personalia',
            'staf humas' => 'user.dashboard.personalia',
            'staf personalia' => 'user.dashboard.personalia',
            'kepala unit rumah tangga' => 'user.dashboard.unit-rumah-tangga',
            'koordinator sarpras' => 'user.dashboard.unit-rumah-tangga',
            'koordinator sarana prasarana' => 'user.dashboard.unit-rumah-tangga',
            'teknisi maintenance' => 'user.dashboard.unit-rumah-tangga',
            'teknisi' => 'user.dashboard.unit-rumah-tangga',
            'petugas kebersihan' => 'user.dashboard.unit-rumah-tangga',
            'janitor' => 'user.dashboard.unit-rumah-tangga',
            'driver' => 'user.dashboard.unit-rumah-tangga',
            'pengemudi' => 'user.dashboard.unit-rumah-tangga',
            'tata usaha urt' => 'user.dashboard.unit-rumah-tangga',
            'tu urt' => 'user.dashboard.unit-rumah-tangga',
            'staf urt' => 'user.dashboard.unit-rumah-tangga',
            'kepala departemen keuangan' => 'user.dashboard.keuangan',
            'kepala keuangan' => 'user.dashboard.keuangan',
            'staf payroll' => 'user.dashboard.keuangan',
            'staf gaji' => 'user.dashboard.keuangan',
            'akuntan' => 'user.dashboard.keuangan',
            'staf pembukuan' => 'user.dashboard.keuangan',
            'staf akuntansi' => 'user.dashboard.keuangan',
            'staf keuangan' => 'user.dashboard.keuangan',
            'kepala unit ti' => 'user.dashboard',
            'kepala unit teknologi informasi' => 'user.dashboard',
            'network & infrastructure administrator' => 'user.dashboard',
            'application & database specialist' => 'user.dashboard',
            'it support' => 'user.dashboard',
            'hardware technician' => 'user.dashboard',
            'teknisi jaringan' => 'user.dashboard',
            'kepala unit pelayanan gizi' => 'user.dashboard',
            'kepala unit gizi & logistik' => 'user.dashboard',
            'ahli gizi' => 'user.dashboard',
            'menu planner' => 'user.dashboard',
            'chef' => 'user.dashboard',
            'staf dapur' => 'user.dashboard',
            'staf logistik bahan pangan' => 'user.dashboard',
            'koordinator logistik' => 'user.dashboard',
            'staf gizi' => 'user.dashboard',
            'staf logistik' => 'user.dashboard',
        ];

        if ($jabatanLower && isset($jabatanMap[$jabatanLower])) {
            $route = $jabatanMap[$jabatanLower];

            return $route === 'sarpras.dashboard'
                ? redirect()->route($route)
                : redirect()->route($route, ['userId' => $userId]);
        }

        if ($jabatanLower) {
            foreach ($jabatanMap as $pattern => $route) {
                if (str_contains($jabatanLower, $pattern)) {
                    return $route === 'sarpras.dashboard'
                        ? redirect()->route($route)
                        : redirect()->route($route, ['userId' => $userId]);
                }
            }
        }

        $userTugas = method_exists($user, 'tugasTambahan')
            ? $user->tugasTambahan->pluck('nama')->all()
            : [];

        if (class_exists(OtherTeacherTask::class)) {
            $userTugas = array_merge($userTugas, OtherTeacherTask::query()
                ->where('teacher_id', $user->id)
                ->where('is_active', true)
                ->pluck('task_name')
                ->all());
        }

        $userTugas = array_values(array_unique(array_filter($userTugas)));

        $tugasMap = [
            'Wali Kelas' => 'user.dashboard.wali-kelas',
            'Koordinator Kurikulum' => 'user.dashboard.koordinator-kurikulum',
            'Koordinator Kesiswaan' => 'user.dashboard.koordinator-kesiswaan',
            'Guru Koordinator OSIPP' => 'osipp.dashboard',
            'Koordinator OSIPP' => 'osipp.dashboard',
            'Pembina OSIPP' => 'osipp.dashboard',
            'Koordinator Ekstrakurikuler' => 'user.dashboard.koordinator-ekskul',
            'Koordinator Laboratorium' => 'user.dashboard.koordinator-lab',
            'Koordinator Sarpras Satuan Pendidikan' => 'user.dashboard.koordinator-sarpras',
            'Koordinator Guru Umum' => 'user.dashboard.koordinator-guru',
            'Koordinator Guru Agama' => 'user.dashboard.koordinator-guru',
            'Koordinator Guru Hadits' => 'user.dashboard.koordinator-guru',
            'Koordinator Guru Bahasa Arab' => 'user.dashboard.koordinator-guru',
            'Koordinator Guru Tahfidz' => 'user.dashboard.koordinator-guru',
        ];

        foreach ($userTugas as $tugas) {
            if (isset($tugasMap[$tugas])) {
                return redirect()->route($tugasMap[$tugas], ['userId' => $userId]);
            }
        }

        $roleDashboardMap = match (true) {
            str_contains($roleName, 'kepala satuan') => 'user.dashboard.satuan-pendidikan',
            str_contains($roleName, 'pimpinan') => 'user.dashboard.pimpinan',
            str_contains($roleName, 'satuan pendidikan') => 'user.dashboard.satuan-pendidikan',
            str_contains($roleName, 'asrama') => 'user.dashboard.asrama',
            str_contains($roleName, 'uks') => 'user.uks.dashboard',
            str_contains($roleName, 'tahfidz') => 'user.dashboard.tahfidz',
            str_contains($roleName, 'bahasa') => 'user.dashboard',
            str_contains($roleName, 'perpustakaan') => 'user.dashboard',
            str_contains($roleName, 'keamanan') => 'user.dashboard',
            str_contains($roleName, 'humas') => 'user.dashboard.personalia',
            str_contains($roleName, 'rumah tangga') => 'user.dashboard.unit-rumah-tangga',
            str_contains($roleName, 'keuangan') => 'user.dashboard.keuangan',
            str_contains($roleName, 'teknologi informasi') => 'user.dashboard',
            str_contains($roleName, 'gizi') => 'user.dashboard',
            default => null,
        };

        if ($roleDashboardMap) {
            return $roleDashboardMap === 'sarpras.dashboard'
                ? redirect()->route($roleDashboardMap)
                : redirect()->route($roleDashboardMap, ['userId' => $userId]);
        }

        return redirect()->route('user.dashboard', ['userId' => $userId]);
    }
}
