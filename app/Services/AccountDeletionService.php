<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\WaliSantri;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Hapus akun wali santri.
 *
 *  1. request(): akun langsung dinonaktifkan, semua token & perangkat push
 *     dicabut, lalu dijadwalkan dihapus setelah GRACE_DAYS hari.
 *  2. purgeDue(): dipanggil harian oleh `accounts:purge-deleted`. Data
 *     pribadi akun dianonimkan, tautan ke santri diputus, akun di-soft-delete.
 *     Bila admin mengaktifkan akun kembali selama masa tenggang, permintaan
 *     dianggap dibatalkan.
 *
 * Data santri (nilai, kehadiran, rapor) adalah arsip sekolah dan tidak disentuh.
 */
class AccountDeletionService
{
    public const GRACE_DAYS = 30;

    public function request(User $user, string $source, ?string $reason = null, ?string $ip = null, ?string $userAgent = null): AccountDeletionRequest
    {
        return DB::transaction(function () use ($user, $source, $reason, $ip, $userAgent) {
            $existing = AccountDeletionRequest::query()
                ->where('user_id', $user->getKey())
                ->where('status', AccountDeletionRequest::STATUS_PENDING)
                ->first();

            $deletion = $existing ?? AccountDeletionRequest::create([
                'user_id' => $user->getKey(),
                'source' => $source,
                'status' => AccountDeletionRequest::STATUS_PENDING,
                'reason' => $reason !== null ? Str::limit(trim($reason), 300, '') : null,
                'ip_address' => $ip,
                'requested_at' => now(),
                'scheduled_for' => now()->addDays(self::GRACE_DAYS),
            ]);

            $user->forceFill(['is_active' => false])->save();
            $this->revokeAccess($user);

            AuditLog::create([
                'user_id' => $user->getKey(),
                'action' => 'ACCOUNT_DELETION_REQUESTED',
                'table_name' => 'users',
                'record_id' => $user->getKey(),
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'metadata' => ['source' => $source, 'request_id' => $deletion->id],
            ]);

            return $deletion;
        });
    }

    /** Proses semua permintaan yang masa tenggangnya sudah lewat. */
    public function purgeDue(): array
    {
        $result = ['completed' => 0, 'cancelled' => 0];

        AccountDeletionRequest::query()
            ->where('status', AccountDeletionRequest::STATUS_PENDING)
            ->where('scheduled_for', '<=', now())
            ->orderBy('id')
            ->each(function (AccountDeletionRequest $deletion) use (&$result) {
                $outcome = $this->purge($deletion);
                $result[$outcome]++;
            });

        return $result;
    }

    /** @return 'completed'|'cancelled' */
    public function purge(AccountDeletionRequest $deletion): string
    {
        return DB::transaction(function () use ($deletion) {
            $user = User::withTrashed()->find($deletion->user_id);

            // Diaktifkan kembali oleh admin selama masa tenggang → batal.
            if ($user !== null && ! $user->trashed() && $user->is_active) {
                $deletion->update([
                    'status' => AccountDeletionRequest::STATUS_CANCELLED,
                    'processed_at' => now(),
                ]);

                return AccountDeletionRequest::STATUS_CANCELLED;
            }

            if ($user !== null) {
                $this->anonymize($user);
            }

            $deletion->update([
                'status' => AccountDeletionRequest::STATUS_COMPLETED,
                'reason' => null,
                'ip_address' => null,
                'processed_at' => now(),
            ]);

            return AccountDeletionRequest::STATUS_COMPLETED;
        });
    }

    private function revokeAccess(User $user): void
    {
        PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $user->getKey())
            ->delete();

        UserDevice::query()->where('user_id', $user->getKey())->delete();
    }

    private function anonymize(User $user): void
    {
        $this->revokeAccess($user);

        WaliSantri::query()->where('user_id', $user->getKey())->get()->each->delete();

        $suffix = Str::lower(Str::random(12));

        $user->forceFill([
            'name' => 'Akun dihapus',
            'name_ar' => null,
            'email' => "deleted-{$suffix}@deleted.invalid",
            'username' => null,
            'password' => Hash::make(Str::random(40)),
            'avatar' => 'default-avatar.jpg',
            'google_id' => null,
            'google_token' => null,
            'two_factor_secret' => null,
            'no_kk' => null,
            'nik_wali' => null,
            'no_hp' => null,
            'remember_token' => null,
            'is_active' => false,
        ])->save();

        if (! $user->trashed()) {
            $user->delete();
        }

        AuditLog::create([
            'user_id' => null,
            'action' => 'ACCOUNT_DELETED',
            'table_name' => 'users',
            'record_id' => $user->getKey(),
        ]);
    }
}
