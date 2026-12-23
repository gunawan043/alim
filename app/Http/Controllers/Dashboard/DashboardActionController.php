<?php

namespace App\Http\Controllers\Dashboard;

use App\Exports\AcademicOperationsExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Dashboard\DashboardAnalyticsService;
use App\Services\Dashboard\DashboardContextService;
use App\Services\Dashboard\DashboardPresenter;
use App\Services\Dashboard\DashboardProfile;
use App\Services\Pdf\DocumentPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Aksi lintas dashboard jabatan: ekspor KPI, konfirmasi broadcast,
 * dan penanda baca broadcast.
 */
class DashboardActionController extends Controller
{
    public function __construct(
        private DashboardContextService $context,
        private DashboardAnalyticsService $analytics,
    ) {}

    /**
     * Ekspor ringkasan KPI dashboard sesuai filter aktif.
     */
    public function export(Request $request, string $userId, string $role)
    {
        $user = $request->user();
        abort_unless((string) $userId === (string) $user->id, 403);
        $this->authorizeRoleExport($user, $role);
        $filters = $this->context->filters($request, $user);
        $data = $this->analytics->build($role, $filters, $user);

        $rows = $this->kpiRows($role, $data, $filters, $user);

        return Excel::download(
            new AcademicOperationsExport(
                'Ringkasan Dashboard '.$this->roleLabel($role),
                $filters['period_label'],
                [
                    ['Unit', $filters['school']?->name ?? 'Semua unit'],
                    ['Jenjang', $filters['grade_level']?->name ?? 'Semua jenjang'],
                    ['Diperbarui', $filters['updated_at'] ? Carbon::parse($filters['updated_at'])->format('d/m/Y H:i') : 'Belum tersedia'],
                ],
                ['Indikator', 'Nilai', 'Keterangan'],
                $rows,
                $filters['school']?->name,
            ),
            'Dashboard-'.str($role)->slug().'-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    public function exportPdf(Request $request, string $userId, string $role)
    {
        $user = $request->user();
        abort_unless((string) $userId === (string) $user->id, 403);
        $this->authorizeRoleExport($user, $role);
        $filters = $this->context->filters($request, $user);
        $data = $this->analytics->build($role, $filters, $user);
        $rows = $this->kpiRows($role, $data, $filters, $user);

        return app(DocumentPdfService::class)->fromView(
            'user.laporan.pdf.akademik-operasional',
            [
                'title' => 'Ringkasan Dashboard '.$this->roleLabel($role),
                'subtitle' => $filters['period_label'],
                'summaryRows' => [
                    ['Unit', $filters['school']?->name ?? 'Semua unit'],
                    ['Jenjang', $filters['grade_level']?->name ?? 'Semua jenjang'],
                ],
                'headings' => ['Indikator', 'Nilai', 'Keterangan'],
                'rows' => $rows,
                'sourceNote' => 'Sumber: data operasional ALIM. Nilai kosong berarti data belum tersedia.',
                'school' => $filters['school'],
                'printedAt' => now(),
            ],
            'Dashboard-'.str($role)->slug().'-'.now()->format('Ymd-His'),
            'portrait',
        );
    }

    /**
     * Konfirmasi baca broadcast (wajib dibaca).
     */
    public function acknowledgeBroadcast(Request $request, string $userId, string $announcementId)
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((string) $userId === (string) $user->id, 403);

        $ok = $this->context->acknowledge($user, $announcementId);

        if (! $ok) {
            return response()->json(['success' => false, 'message' => 'Broadcast tidak ditemukan.'], 404);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Ambil daftar broadcast aktif (dipakai polling ringan / refresh).
     */
    public function broadcasts(Request $request, string $userId)
    {
        $user = $request->user();
        abort_unless((string) $userId === (string) $user->id, 403);
        $filters = $this->context->filters($request, $user);

        return response()->json([
            'items' => $this->context->pendingBroadcasts($user, $filters)->values(),
        ]);
    }

    /**
     * Baris ekspor = KPI yang sama dengan yang tampil di dashboard role itu.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function kpiRows(string $role, array $data, array $filters, User $user): array
    {
        $kpis = app(DashboardPresenter::class)->present($role, $data, $filters, $user)['kpis'];

        return array_map(function (array $kpi) {
            $value = $kpi['value'];
            $formatted = $value === null ? '—' : (is_numeric($value) ? number_format((float) $value, (float) $value == (int) $value ? 0 : 2, ',', '.') : (string) $value);

            return [$kpi['label'], $formatted.($value !== null && $kpi['unit'] ? ' '.$kpi['unit'] : ''), (string) ($kpi['note'] ?? '')];
        }, $kpis);
    }

    /**
     * Ekspor hanya untuk dashboard yang memang bisa dibuka pengguna.
     * Sebelumnya slug role bebas, mis. guru mengekspor ringkasan "pimpinan".
     */
    private function authorizeRoleExport(User $user, string $role): void
    {
        abort_unless(array_key_exists($role, DashboardProfile::GROUPS), 404);

        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return;
        }

        $requiredRoles = match ($role) {
            'super-admin' => [],
            'pimpinan' => ['Pimpinan'],
            'personalia' => ['Humas Personalia', 'Personalia'],
            'keuangan' => ['Keuangan', 'Satuan Pendidikan'],
            'asrama' => ['Asrama'],
            'tahfidz' => ['Departemen Tahfidz'],
            'uks' => ['UKS'],
            'unit-rumah-tangga' => ['Unit Rumah Tangga'],
            default => ['Satuan Pendidikan', 'Pimpinan'],
        };

        abort_unless($requiredRoles !== [] && $user->hasAnyRole($requiredRoles), 403);
    }

    private function roleLabel(string $role): string
    {
        return match ($role) {
            'satuan-pendidikan' => 'Satuan Pendidikan',
            'pimpinan' => 'Pimpinan',
            'asrama' => 'Asrama',
            'tahfidz' => 'Tahfidz',
            'keuangan' => 'Keuangan',
            'personalia' => 'Humas & Personalia',
            'uks' => 'UKS',
            'unit-rumah-tangga' => 'Unit Rumah Tangga',
            'super-admin' => 'Super Admin',
            default => ucwords(str_replace('-', ' ', $role)),
        };
    }
}
