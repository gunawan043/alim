<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/mobile/v1/auth/account-deletion
 *
 * Wali meminta akunnya dihapus dari dalam aplikasi. Akun langsung
 * dinonaktifkan dan semua sesi dicabut; data pribadi dianonimkan setelah
 * masa tenggang (lihat AccountDeletionService).
 */
class AccountDeletionController extends Controller
{
    public function __construct(private readonly AccountDeletionService $deletions) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ], [
            'reason.max' => 'Alasan maksimal 300 karakter.',
        ]);

        $deletion = $this->deletions->request(
            user: $request->user(),
            source: AccountDeletionRequest::SOURCE_APP,
            reason: $data['reason'] ?? null,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Permintaan hapus akun diterima. Akun dinonaktifkan dan akan dihapus permanen setelah '
                .AccountDeletionService::GRACE_DAYS.' hari.',
            'data' => [
                'status' => $deletion->status,
                'scheduled_for' => $deletion->scheduled_for->toIso8601String(),
            ],
        ], 202);
    }
}
