<?php

namespace App\Http\Controllers\Sarpras;

use App\Support\TransaksiKunci;

use App\Models\Asset;
use App\Services\Sarpras\AssetEventLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SarprasDisposalController extends SarprasBaseController
{
    public function __construct()
    {
        $this->authorizeResource(Asset::class, 'asset');
    }

    public function pending()
    {
        // Antrean = usulan yang belum dieksekusi. Aset yang sudah dihapus
        // (condition = dihapus) tidak boleh muncul lagi di antrean.
        $candidates = Asset::query()
            ->where(function ($q) {
                $q->where(fn ($qq) => $qq->whereNotNull('disposal_date')->where('condition', '!=', 'dihapus'))
                    ->orWhere(fn ($qq) => $qq->where('condition', 'dihapus')->whereNull('disposal_date'));
            })
            ->with(['category:id,name', 'room:id,room_name'])
            ->orderBy('updated_at', 'desc')
            ->limit(50)
            ->get();

        return view('sarpras.disposal.pending', compact('candidates'));
    }

    /**
     * Langkah pertama prosedur penghapusan: unit/URT mengusulkan aset.
     * Aset belum dihapus sampai Kepala URT menyetujui.
     */
    public function propose(string $userId, Asset $asset, Request $request): RedirectResponse|JsonResponse
    {
        if ($asset->condition === 'dihapus') {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'error' => 'Aset sudah dihapus.'], 422)
                : back()->with('error', 'Aset ini sudah dihapus dari inventaris.');
        }

        $isUnitOwner = in_array($asset->work_unit_id, $this->accessibleWorkUnitIds(), true);

        if (! $this->isCentralSarpras() && ! $isUnitOwner) {
            abort(403, 'Anda hanya dapat mengusulkan penghapusan aset milik satuan kerja Anda.');
        }

        $data = $request->validate([
            'disposal_method' => 'required|in:sell,scrap,transfer,donate,destroy',
            'disposal_reason' => 'required|string|max:500',
            'disposal_value' => 'nullable|numeric|min:0',
        ]);

        $asset->update([
            'disposal_method' => $data['disposal_method'],
            'disposal_reason' => $data['disposal_reason'],
            'disposal_value' => $data['disposal_value'] ?? null,
            'disposal_date' => now(),
        ]);

        app(AssetEventLogger::class)->logAssetStatusChanged(
            $asset,
            $asset->condition ?: 'active',
            'disposal_proposed',
            'Usulan penghapusan: '.$data['disposal_reason']
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('sarpras.disposal.pending')
            ->with('success', 'Usulan penghapusan dikirim. Menunggu persetujuan Kepala URT.');
    }

    public function approve(string $userId, Asset $asset, Request $request): RedirectResponse|JsonResponse
    {
        if (! canPermission('sarpras_disposal_approve')) {
            return response()->json(['success' => false, 'error' => 'forbidden'], 403);
        }

        $data = $request->validate([
            'disposal_method' => 'required|in:sell,scrap,transfer,donate,destroy',
            'disposal_reason' => 'required|string|max:500',
            'disposal_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        TransaksiKunci::jalankan(function () use ($asset, $data) {
            $previousCondition = $asset->condition;

            $asset->update([
                'condition' => 'dihapus',
                'is_active' => false,
                'disposal_method' => $data['disposal_method'],
                'disposal_value' => $data['disposal_value'] ?? null,
                'disposal_date' => now(),
                'disposal_reason' => $data['disposal_reason'],
            ]);

            // Log to asset events
            $logger = app(AssetEventLogger::class);
            $logger->logAssetStatusChanged(
                $asset,
                $previousCondition ?: 'active',
                'dihapus',
                $data['disposal_reason']
            );
        });

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'Aset telah dihapus dari inventaris.');
    }

    public function reject(string $userId, Asset $asset, Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $previousCondition = $asset->condition;

        $payload = [
            'disposal_reason' => null,
            'disposal_method' => null,
            'disposal_date' => null,
            'disposal_value' => null,
        ];

        // Penghapusan dibatalkan: aset tidak boleh tetap berstatus 'dihapus'
        // (kalau tidak, ia akan terus muncul di antrean penghapusan).
        if ($previousCondition === 'dihapus') {
            $payload['condition'] = 'rusak_berat';
            $payload['is_active'] = true;
        }

        $asset->update($payload);

        $logger = app(AssetEventLogger::class);
        $logger->logAssetStatusChanged(
            $asset,
            'disposal_proposed',
            'active',
            'Rejected disposal: '.$data['reason']
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'Penolakan penghapusan aset dicatat.');
    }

    public function recordSale(string $userId, Asset $asset, Request $request): JsonResponse
    {
        if (! in_array($asset->condition, ['dihapus', null], true)) {
            return response()->json([
                'success' => false,
                'error' => 'Aset tidak dalam status disposisi.',
            ], 422);
        }

        $data = $request->validate([
            'sale_price' => 'required|numeric|min:0',
            'buyer_name' => 'required|string|max:255',
            'sale_date' => 'required|date',
            'receipt_no' => 'nullable|string|max:100',
        ]);

        TransaksiKunci::jalankan(function () use ($asset, $data) {
            $asset->update([
                'disposal_value' => $data['sale_price'],
                'disposal_date' => $data['sale_date'],
                'disposal_reason' => 'Sold to '.$data['buyer_name'].' ('.($data['receipt_no'] ?? '-').')',
                'is_active' => false,
                'condition' => 'dihapus',
            ]);

            $logger = app(AssetEventLogger::class);
            $logger->logAssetStatusChanged(
                $asset,
                'disposed',
                'sold',
                'Asset sold to '.$data['buyer_name']
            );
        });

        return response()->json(['success' => true]);
    }
}
