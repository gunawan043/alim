<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pencatat tindakan istimewa ke tabel audit_logs.
 *
 * Dipakai untuk aksi yang mengubah akses atau identitas (View As, Login As,
 * peran, izin, status akun, cache sistem, siaran). Pencatatan tidak boleh
 * menggagalkan aksi utamanya: bila penulisan audit gagal, kesalahan dicatat
 * ke log aplikasi dan aksi tetap berjalan.
 */
final class AuditTrail
{
    /** Awalan aksi yang dianggap "istimewa" untuk laporan keamanan. */
    public const PRIVILEGED_ACTIONS = [
        'view_as.role',
        'view_as.login_as',
        'view_as.login_as_denied',
        'view_as.restore',
        'impersonate.start',
        'impersonate.stop',
        'role.created',
        'role.updated',
        'role.deleted',
        'user.created',
        'user.updated',
        'user.deleted',
        'user.roles_changed',
        'user.status_changed',
        'permission.created',
        'permission.updated',
        'permission.deleted',
        'ADMIN_PASSWORD_RESET',
        'system.cache_cleared',
        'LOGIN_IP_BLOCKED',
        'LOGIN_IP_UNBLOCKED',
        'LOGIN_ACCOUNT_UNLOCKED',
        'broadcast.sent',
        'announcement.published',
        'token.revoked',
        'secure_token.revoked',
        'failed_jobs.retried',
        'failed_jobs.retried_all',
        'failed_jobs.deleted',
        'failed_jobs.flushed',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $action,
        Model|string|null $subject = null,
        array $metadata = [],
        ?string $actorId = null,
    ): ?AuditLog {
        try {
            $request = request();

            [$table, $recordId, $recordType] = self::describeSubject($subject);

            if ($subject instanceof Model && $recordId === null && $subject->getKey() !== null) {
                $metadata = ['record_key' => (string) $subject->getKey()] + $metadata;
            }

            // created_at diisi aplikasi (zona waktu app), bukan default DB yang bisa UTC.
            return AuditLog::forceCreate([
                'user_id' => $actorId ?? auth()->id(),
                'action' => $action,
                'table_name' => $table,
                'record_id' => $recordId,
                'record_type' => $recordType,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'metadata' => $metadata === [] ? null : $metadata,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Audit trail gagal ditulis', ['action' => $action, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private static function describeSubject(Model|string|null $subject): array
    {
        if ($subject instanceof Model) {
            $key = (string) $subject->getKey();

            // Kolom record_id bertipe UUID; kunci non-UUID cukup disimpan di metadata.
            return [$subject->getTable(), Str::isUuid($key) ? $key : null, $subject::class];
        }

        return [$subject, null, null];
    }
}
