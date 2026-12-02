<?php

namespace App\Http\Controllers\Sarpras;

use App\Support\TransaksiKunci;

use App\Events\Sarpras\AssetQrScanned;
use App\Http\Requests\Sarpras\BulkAuditSubmitRequest;
use App\Http\Requests\Sarpras\QrAuditSubmitRequest;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\QrScanHistory;
use App\Services\Ljk\LjkQrRenderer;
use App\Services\Pdf\DocumentPdfService;
use App\Services\Sarpras\AssetEventLogger;
use App\Services\Sarpras\PhotoProofService;
use App\Support\Qr\QrBranding;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SarprasQRController extends SarprasBaseController
{
    public function __construct(
        public AssetEventLogger $eventLogger,
        protected PhotoProofService $photos,
    ) {
        parent::__construct();
    }

    /**
     * Halaman utama QR Code & Audit
     */
    public function index(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $query = Asset::where('is_active', true);
        if ($schoolId) {
            $query->where('school_id', $schoolId);
        }

        $totalAssets = (clone $query)->count();
        $withQR = (clone $query)->whereNotNull('qr_generated_at')->count();
        $withoutQR = $totalAssets - $withQR;

        return view('sarpras.qr.index', compact('totalAssets', 'withQR', 'withoutQR'));
    }

    /**
     * Generate QR untuk semua aset yang belum punya QR
     */
    public function generateAll(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $query = Asset::where('is_active', true)->whereNull('qr_generated_at');
        if ($schoolId) {
            $query->where('school_id', $schoolId);
        }

        $assets = (clone $query)->get();
        $updated = $query->update([
            'qr_generated_at' => Carbon::now(),
        ]);

        foreach ($assets as $asset) {
            try {
                $this->eventLogger->logQrGenerated($asset, auth()->id());
            } catch (\Throwable $e) {
                Log::error('AssetEventLogger::logQrGenerated failed for asset '.$asset->id.': '.$e->getMessage());
            }
        }

        return back()->with('success', "QR code berhasil di-generate untuk {$updated} aset.");
    }

    /**
     * Generate QR untuk aset tertentu
     */
    public function generateOne(string $userId, Request $request, string $id)
    {
        $asset = Asset::findOrFail($id);
        $this->authorizeAssetAccess($asset, $request);

        $asset->update(['qr_generated_at' => Carbon::now()]);

        try {
            $this->eventLogger->logQrGenerated($asset, auth()->id());
        } catch (\Throwable $e) {
            Log::error('AssetEventLogger::logQrGenerated failed for asset '.$asset->id.': '.$e->getMessage());
        }

        return back()->with('success', 'QR code berhasil di-generate.');
    }

    /**
     * Print QR Label - generate PDF untuk print
     */
    public function printLabel(Request $request)
    {
        // Halaman cetak langsung menghasilkan PDF; tidak ada lagi preview HTML
        // yang meminta pengguna menekan tombol cetak browser.
        return $this->downloadPdf($request);
    }

    /**
     * Bulk generate + download QR labels as PDF.
     * Aset bermode "group" dicetak satu label per kelompok.
     */
    public function downloadPdf(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $query = Asset::with(['room', 'room.school', 'school', 'category'])->where('is_active', true);
        if ($schoolId) {
            $query->where('school_id', $schoolId);
        }
        if ($request->filled('room_id')) {
            $query->where('room_id', $request->room_id);
        }
        if ($request->filled('asset_id')) {
            $query->whereKey($request->asset_id);
        }

        $assets = $query->orderBy('asset_name')->limit(200)->get();

        if ($assets->isEmpty()) {
            return back()->with('error', 'Tidak ada aset untuk dicetak.');
        }

        $labels = $this->buildLabels($assets);

        $backgroundPath = storage_path('app/public/templates/qr-template-a6.png');
        $backgroundData = is_file($backgroundPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($backgroundPath))
            : null;

        return app(DocumentPdfService::class)->fromView(
            'sarpras.qr.pdf',
            compact('labels', 'backgroundData'),
            'QR-Aset-'.date('Ymd'),
            'portrait',
            'A4',
            'attachment',
        );
    }

    /**
     * Siapkan data label: satu baris per unit (individual) atau per kelompok (group).
     */
    private function buildLabels($assets): array
    {
        $labels = [];
        $seenGroups = [];

        foreach ($assets as $asset) {
            if ($asset->isGroupQr()) {
                if (isset($seenGroups[$asset->qr_group_key])) {
                    continue;
                }
                $seenGroups[$asset->qr_group_key] = true;

                $labels[] = [
                    'name' => $asset->category?->name ?? $asset->asset_name,
                    'code' => 'Kelompok '.$asset->qrGroupMembers()->count().' unit',
                    'room' => $asset->room?->room_name,
                    'school' => $asset->room?->school?->name ?? $asset->school?->name,
                    'year' => $asset->acquisition_year,
                    'url' => $asset->qrScanUrl(),
                    'mode' => Asset::QR_MODE_GROUP,
                ];

                continue;
            }

            $labels[] = [
                'name' => $asset->asset_name,
                'code' => $asset->asset_code,
                'room' => $asset->room?->room_name,
                'school' => $asset->room?->school?->name ?? $asset->school?->name,
                'year' => $asset->acquisition_year,
                'url' => $asset->qrScanUrl(),
                'mode' => Asset::QR_MODE_INDIVIDUAL,
            ];
        }

        foreach ($labels as $index => $label) {
            $labels[$index]['qr'] = LjkQrRenderer::pngDataUri($label['url'], 1000, 2, 'Q', QrBranding::logoPath(), QrBranding::ratio());
        }

        return $labels;
    }

    /**
     * Gambar QR aset (SVG) untuk ditampilkan di halaman detail.
     */
    public function image(string $userId, Request $request, string $id)
    {
        $asset = Asset::findOrFail($id);
        $this->authorizeAssetAccess($asset, $request);

        $size = max(240, min(800, (int) $request->query('size', 480)));
        $png = LjkQrRenderer::png($asset->qrScanUrl(), $size, 5, 'Q', QrBranding::logoPath(), QrBranding::ratio());

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * Ubah mode QR: per unit (aset elektronik/besar) atau seragam per kelompok.
     */
    public function setMode(string $userId, Request $request, string $id)
    {
        $asset = Asset::findOrFail($id);
        $this->authorizeAssetAccess($asset, $request);

        if (! ($this->isCentralSarpras() || $this->isUrtLeadership() || $this->isUnitSarprasOfficer())) {
            abort(403, 'Hanya pengelola Sarpras yang dapat mengubah mode QR.');
        }

        $validated = $request->validate([
            'qr_mode' => 'required|in:'.implode(',', array_keys(Asset::QR_MODE_OPTIONS)),
        ]);

        $asset->update([
            'qr_mode' => $validated['qr_mode'],
            'qr_group_key' => null,
            'qr_generated_at' => Carbon::now(),
        ]);

        return back()->with('success', 'Mode QR diubah menjadi: '.$asset->fresh()->qrModeLabel().'.');
    }

    /**
     * QR Scanner - halaman scan
     */
    public function scanner(Request $request)
    {
        $canManage = $this->isCentralSarpras()
            || $this->isUnitSarprasOfficer()
            || $this->canViewAll($request);

        return view('sarpras.qr.scanner', compact('canManage'));
    }

    /**
     * Lookup aset via QR code (scanned data) — JSON API for scanner
     */
    public function lookup(Request $request)
    {
        $code = $request->get('code');

        // QR seragam kelompok: arahkan ke halaman daftar unit.
        if ($code && (str_contains($code, '/scan/group/') || str_starts_with($code, 'GRP-'))) {
            $key = str_contains($code, '/scan/group/')
                ? trim(substr($code, strpos($code, '/scan/group/') + strlen('/scan/group/')))
                : trim($code);

            if (! Asset::where('qr_group_key', $key)->exists()) {
                return $this->notFound('Kelompok aset tidak ditemukan.');
            }

            return $this->ok([
                'redirect' => route('sarpras.assets.scan.group', ['key' => $key]),
            ], 'QR kelompok terdeteksi.');
        }

        // Support both URL format and asset code format
        if ($code && str_contains($code, '/sarpras/aset/')) {
            $parts = explode('/sarpras/aset/', $code);
            $id = trim(end($parts));
        } elseif ($code && str_contains($code, '/sarpras/scan/')) {
            $parts = explode('/sarpras/scan/', $code);
            $id = trim(end($parts));
        } else {
            $id = $code;
        }

        if (! $id) {
            return $this->fail('Kode QR tidak valid.', 422);
        }

        $asset = Asset::with(['room', 'room.school', 'category', 'photos'])
            ->where('id', $id)
            ->orWhere('asset_code', $id)
            ->first();

        if (! $asset) {
            return $this->notFound('Aset tidak ditemukan.');
        }

        $payload = [
            'id' => $asset->id,
            'asset_code' => $asset->asset_code,
            'asset_name' => $asset->asset_name,
            'brand' => $asset->brand,
            'model' => $asset->model,
            'room_name' => $asset->room?->room_name,
            'school_name' => $asset->room?->school?->name,
            'condition' => $asset->condition,
            'status' => $asset->status,
            'photo' => $asset->photos->first()?->photo_path
                ? asset('storage/'.$asset->photos->first()->photo_path)
                : null,
        ];

        // Record scan history and dispatch event (best-effort, never break the lookup)
        if ($request->user()) {
            try {
                $scan = QrScanHistory::create([
                    'asset_id' => $asset->id,
                    'scanned_by' => $request->user()->id,
                    'scan_type' => 'qr',
                    'lookup_value' => (string) ($asset->asset_code ?: $code),
                    'source' => $request->header('X-QR-Source', 'mobile-scanner'),
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                    'purpose' => 'scan',
                ]);
                AssetQrScanned::dispatch($asset, $scan, $request->user());
            } catch (\Throwable $e) {
                Log::warning('Asset QR scan history recording failed', [
                    'asset_id' => $asset->id,
                    'scanner_id' => $request->user()->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->ok(['asset' => $payload], 'Aset ditemukan.');
    }

    /**
     * Halaman lookup manual (non-scanner) — render view blade
     */
    public function lookupPage(Request $request)
    {
        return view('sarpras.qr.lookup');
    }

    /**
     * Audit aset via QR scan
     */
    public function audit(string $userId, Request $request, string $id)
    {
        $asset = Asset::with(['room', 'room.school', 'category', 'photos', 'loans'])
            ->findOrFail($id);
        $this->authorizeAssetAccess($asset, $request);

        return view('sarpras.qr.audit', compact('asset'));
    }

    /**
     * Submit audit hasil scan
     */
    public function auditSubmit(string $userId, QrAuditSubmitRequest $request, string $id)
    {
        $asset = Asset::findOrFail($id);
        $this->authorizeAssetAccess($asset, $request);

        $validated = $request->validated();

        $asset->update([
            'condition' => $validated['condition'],
            'last_condition_update' => Carbon::today(),
            'last_audit_by' => auth()->id(),
            'last_audit_date' => Carbon::today(),
        ]);

        // Upload foto audit
        if (! empty($validated['photos'])) {
            foreach ($validated['photos'] as $photo) {
                $stored = $this->photos->store($photo, null, 'assets/audit');
                AssetPhoto::create([
                    'asset_id' => $asset->id,
                    'photo_path' => $stored['path'],
                    'photo_url' => $stored['url'],
                    'caption' => 'Audit - '.Carbon::now()->format('d/m/Y H:i'),
                    'uploaded_by' => auth()->id(),
                ]);
            }
        }

        return redirect()->route('sarpras.qr.scanner')
            ->with('success', 'Audit aset "'.$asset->asset_name.'" berhasil disimpan.');
    }

    /**
     * Halaman audit massal (mobile-friendly)
     */
    public function bulkAudit(Request $request)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $query = Asset::where('is_active', true)
            ->whereNotNull('qr_generated_at')
            ->whereIn('condition', ['rusak_ringan', 'rusak_sedang', 'rusak_berat']);

        if ($schoolId) {
            $query->where('school_id', $schoolId);
        }

        $assets = $query->orderBy('condition', 'desc')->paginate(20)->withQueryString();

        return view('sarpras.qr.bulk-audit', compact('assets'));
    }

    /**
     * Submit bulk audit
     */
    public function bulkAuditSubmit(BulkAuditSubmitRequest $request)
    {
        $validated = $request->validated();
        $count = 0;

        TransaksiKunci::jalankan(function () use ($validated, &$count) {
            foreach ($validated['audits'] as $audit) {
                $asset = Asset::find($audit['asset_id']);
                if ($asset) {
                    $asset->update([
                        'condition' => $audit['condition'],
                        'last_condition_update' => Carbon::today(),
                        'last_audit_by' => auth()->id(),
                        'last_audit_date' => Carbon::today(),
                    ]);
                    $count++;
                }
            }
        });

        return redirect()->route('sarpras.qr.bulk-audit')
            ->with('success', "Bulk audit berhasil disimpan untuk {$count} aset.");
    }
}
