<?php

declare(strict_types=1);

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Security\SecurityReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Laporan Keamanan Sistem (Super Admin / System Admin).
 *
 * Akses dijaga middleware `super.or.system` pada grup route `{userId}/sa`.
 */
class SystemSecurityReportController extends Controller
{
    public function index(Request $request, string $userId, SecurityReportService $report): View
    {
        return view('super-admin.security-report.index', $report->build() + [
            'userId' => $userId,
            'actionLabels' => self::ACTION_LABELS,
        ]);
    }

    /** Label Indonesia untuk aksi audit istimewa. */
    public const ACTION_LABELS = [
        'view_as.role' => 'View As (peran)',
        'view_as.login_as' => 'Login As pengguna',
        'view_as.login_as_denied' => 'Login As ke admin ditolak',
        'view_as.restore' => 'Kembali ke akun admin',
        'impersonate.start' => 'Impersonasi dimulai',
        'impersonate.stop' => 'Impersonasi selesai',
        'role.created' => 'Peran dibuat',
        'role.updated' => 'Peran diubah',
        'role.deleted' => 'Peran dihapus',
        'user.created' => 'Akun dibuat',
        'user.updated' => 'Akun diubah',
        'user.deleted' => 'Akun dihapus',
        'user.roles_changed' => 'Peran akun diubah',
        'user.status_changed' => 'Status akun diubah',
        'permission.created' => 'Izin dibuat',
        'permission.updated' => 'Izin diubah',
        'permission.deleted' => 'Izin dihapus',
        'ADMIN_PASSWORD_RESET' => 'Reset password oleh admin',
        'system.cache_cleared' => 'Cache sistem dibersihkan',
        'LOGIN_IP_BLOCKED' => 'IP diblokir',
        'LOGIN_IP_UNBLOCKED' => 'Blokir IP dibuka',
        'LOGIN_ACCOUNT_UNLOCKED' => 'Akun dibuka kuncinya',
        'broadcast.sent' => 'Broadcast dikirim',
        'announcement.published' => 'Pengumuman diterbitkan',
        'token.revoked' => 'Token dicabut',
        'secure_token.revoked' => 'Secure token dicabut',
        'failed_jobs.retried' => 'Failed job diulang',
        'failed_jobs.retried_all' => 'Semua failed job diulang',
        'failed_jobs.deleted' => 'Failed job dihapus',
        'failed_jobs.flushed' => 'Semua failed job dihapus',
    ];
}
