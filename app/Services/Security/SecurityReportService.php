<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\FailedLoginAttempt;
use App\Models\LoginActivity;
use App\Models\User;
use App\Support\AuditTrail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data laporan keamanan sistem untuk Super Admin.
 *
 * Semua angka dihitung dari tabel yang sudah ada (login_activities,
 * failed_login_attempts, audit_logs, users, personal_access_tokens).
 */
class SecurityReportService
{
    public const TREND_DAYS = 14;

    public const WINDOW_DAYS = 7;

    /** Ambang percobaan gagal per IP / akun dalam jendela laporan yang patut dicek. */
    public const ATTENTION_THRESHOLD = 10;

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $since = now()->subDays(self::WINDOW_DAYS);

        return [
            'summary' => $this->summary($since),
            'trend' => $this->trend(self::TREND_DAYS),
            'topIps' => $this->topFailedIps($since),
            'topAccounts' => $this->topTargetedAccounts($since),
            'lockedUsers' => User::locked()->orderBy('locked_until')->limit(10)->get(['id', 'name', 'email', 'locked_until', 'failed_login_attempts']),
            'blockedIps' => FailedLoginAttempt::query()
                ->where('locked_reason', 'ip')
                ->where('locked_until', '>', now())
                ->orderBy('locked_until')
                ->limit(10)
                ->get(),
            'privilegedActions' => $this->privilegedActions(25),
            'privilegedCounts' => $this->privilegedCounts($since),
            'adminsWithoutTotp' => $this->adminsWithoutAuthenticator(),
            'windowDays' => self::WINDOW_DAYS,
            'trendDays' => self::TREND_DAYS,
            'threshold' => self::ATTENTION_THRESHOLD,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function summary(Carbon $since): array
    {
        $window = LoginActivity::query()->where('created_at', '>=', $since);

        return [
            'success' => (clone $window)->where('event', 'login_success')->count(),
            'failed' => (clone $window)->failed()->count(),
            'suspicious' => (clone $window)->suspicious()->count(),
            'locked_users' => User::locked()->count(),
            'blocked_ips' => FailedLoginAttempt::query()->where('locked_reason', 'ip')->where('locked_until', '>', now())->count(),
            'privileged' => AuditLog::query()->whereIn('action', AuditTrail::PRIVILEGED_ACTIONS)->where('created_at', '>=', $since)->count(),
            'admins_without_totp' => $this->adminsWithoutAuthenticator()->count(),
            'active_tokens' => $this->activeTokenCount(),
        ];
    }

    /**
     * Tren harian: berhasil, gagal, mencurigakan.
     *
     * @return array{labels: list<string>, success: list<int>, failed: list<int>, suspicious: list<int>}
     */
    public function trend(int $days): array
    {
        $start = now()->subDays($days - 1)->startOfDay();

        $rows = LoginActivity::query()
            ->where('created_at', '>=', $start)
            ->get(['event', 'is_suspicious', 'created_at']);

        $failedEvents = ['login_failed', 'login_blocked', 'account_locked', 'ip_blocked', 'otp_failed', '2fa_failed'];
        $byDay = $rows->groupBy(fn (LoginActivity $row) => $row->created_at->toDateString());

        $result = ['labels' => [], 'success' => [], 'failed' => [], 'suspicious' => []];

        for ($i = 0; $i < $days; $i++) {
            $day = $start->copy()->addDays($i);
            $items = $byDay->get($day->toDateString(), collect());

            $result['labels'][] = $day->translatedFormat('d M');
            $result['success'][] = $items->where('event', 'login_success')->count();
            $result['failed'][] = $items->whereIn('event', $failedEvents)->count();
            $result['suspicious'][] = $items->where('is_suspicious', true)->count();
        }

        return $result;
    }

    /**
     * IP dengan percobaan gagal terbanyak, beserta jumlah akun berbeda yang dicoba.
     *
     * @return Collection<int, object>
     */
    public function topFailedIps(Carbon $since, int $limit = 8): Collection
    {
        return LoginActivity::query()
            ->select('ip_address', DB::raw('COUNT(*) as attempts'), DB::raw('COUNT(DISTINCT email) as accounts'), DB::raw('MAX(created_at) as last_at'))
            ->failed()
            ->where('created_at', '>=', $since)
            ->whereNotNull('ip_address')
            ->groupBy('ip_address')
            ->orderByDesc('attempts')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => (object) [
                'ip_address' => $row->ip_address,
                'attempts' => (int) $row->attempts,
                'accounts' => (int) $row->accounts,
                'last_at' => $row->last_at ? Carbon::parse($row->last_at) : null,
            ]);
    }

    /**
     * Akun (email) yang paling sering gagal masuk.
     *
     * @return Collection<int, object>
     */
    public function topTargetedAccounts(Carbon $since, int $limit = 8): Collection
    {
        $rows = LoginActivity::query()
            ->select('email', DB::raw('COUNT(*) as attempts'), DB::raw('COUNT(DISTINCT ip_address) as ips'), DB::raw('MAX(created_at) as last_at'))
            ->failed()
            ->where('created_at', '>=', $since)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->groupBy('email')
            ->orderByDesc('attempts')
            ->limit($limit)
            ->get();

        $users = User::query()
            ->whereIn('email', $rows->pluck('email')->filter()->all())
            ->get(['id', 'name', 'email', 'locked_until'])
            ->keyBy(fn (User $user) => strtolower((string) $user->email));

        return $rows->map(function ($row) use ($users) {
            $user = $users->get(strtolower((string) $row->email));

            return (object) [
                'email' => $row->email,
                'user' => $user,
                'exists' => $user !== null,
                'is_locked' => $user?->locked_until?->isFuture() ?? false,
                'attempts' => (int) $row->attempts,
                'ips' => (int) $row->ips,
                'last_at' => $row->last_at ? Carbon::parse($row->last_at) : null,
            ];
        });
    }

    /**
     * @return Collection<int, AuditLog>
     */
    public function privilegedActions(int $limit): Collection
    {
        return AuditLog::query()
            ->with('user:id,name,email')
            ->whereIn('action', AuditTrail::PRIVILEGED_ACTIONS)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array<string, int>
     */
    public function privilegedCounts(Carbon $since): array
    {
        return AuditLog::query()
            ->select('action', DB::raw('COUNT(*) as total'))
            ->whereIn('action', AuditTrail::PRIVILEGED_ACTIONS)
            ->where('created_at', '>=', $since)
            ->groupBy('action')
            ->orderByDesc('total')
            ->pluck('total', 'action')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Akun admin aktif (System Admin atau peran Super Admin) yang belum
     * mengaktifkan autentikator (TOTP).
     *
     * @return Collection<int, User>
     */
    public function adminsWithoutAuthenticator(): Collection
    {
        if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
            return collect();
        }

        return User::query()
            ->where(function ($query) {
                $query->where('is_system_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('name', 'Super Admin'));
            })
            ->where(fn ($query) => $query->whereNull('is_active')->orWhere('is_active', true))
            ->whereNull('two_factor_confirmed_at')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'last_login_at']);
    }

    private function activeTokenCount(): int
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return 0;
        }

        return DB::table('personal_access_tokens')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();
    }
}
