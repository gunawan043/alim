<?php

namespace App\Http\Controllers;

use App\Exports\DormitoryRoomsTemplateExport;
use App\Exports\DormitorySantriPlacementTemplateExport;
use App\Imports\DormitoryRoomsImport;
use App\Models\Dormitory;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Services\Dormitory\DormitoryPlacementImportService;
use App\Services\Dormitory\DormitoryPlacementReader;
use App\Services\Dormitory\DormitoryPlacementSpreadsheetReader;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DormitoryImportController extends Controller
{
    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);
        $reader = new DormitoryPlacementReader($dormitory);
        $students = $reader->students();

        return view('dormitory.imports.index', [
            'dormitory' => $dormitory,
            'userId' => $userId,
            'roomCount' => DormitoryRoom::where('dormitory_id', $asramaUuid)->count(),
            'wingCount' => DormitoryWing::where('dormitory_id', $asramaUuid)->count(),
            'studentCount' => $students->count(),
            'unplacedCount' => $students->filter(fn ($row) => $row['km'] === '')->count(),
        ]);
    }

    public function roomsTemplate(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);

        return (new DormitoryRoomsTemplateExport($dormitory))->download(
            'template_import_kamar_'.strtolower($dormitory->code ?: 'asrama').'.xlsx'
        );
    }

    public function roomsStore(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:5120',
        ], [
            'file.required' => 'Pilih berkas template yang sudah diisi.',
        ]);

        $import = new DormitoryRoomsImport($asramaUuid, $dormitory->gender ?? 'putra', $userId);

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Berkas tidak dapat dibaca. Pastikan memakai template Gedung & Kamar yang diunduh dari halaman ini.');
        }

        $message = "Import selesai: {$import->created} kamar baru, {$import->updated} kamar diperbarui, {$import->skipped} baris dilewati.";

        return redirect()
            ->route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with($import->errors === [] ? 'success' : 'warning', $message)
            ->with('import_errors', $import->errors);
    }

    /**
     * Unduh template penempatan yang sudah diisi penempatan berjalan.
     * Semua santri aktif satuan pendidikan asrama ikut, termasuk yang belum
     * mendapat kamar (kolom KM kosong untuk diisi pengguna).
     */
    public function placementTemplate(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);

        return (new DormitorySantriPlacementTemplateExport($dormitory))->download(
            'template_penempatan_santri_'.strtolower($dormitory->code ?: 'asrama').'.xlsx'
        );
    }

    /**
     * Langkah 1: baca berkas dan tampilkan rencana (belum ada yang disimpan).
     */
    public function placementPreview(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'Pilih berkas template yang sudah diisi.',
        ]);

        try {
            $readerService = app(DormitoryPlacementSpreadsheetReader::class);
            $rows = $readerService->read($request->file('file'));
            $roomPlans = $readerService->readRoomPlans($request->file('file'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Berkas tidak dapat dibaca. Pastikan memakai template yang diunduh dari halaman ini.');
        }

        if ($rows === []) {
            return back()->with('error', 'Tidak ada baris yang terbaca. Header kolom NISN dan KM harus ada seperti pada template.');
        }

        $service = (new DormitoryPlacementImportService($dormitory))->withRoomPlans($roomPlans);
        $preview = $service->preview($rows);
        $reader = new DormitoryPlacementReader($dormitory);

        // Rencana disimpan di sesi: langkah "terapkan" memakai rencana yang
        // sudah dilihat pengguna, bukan membaca ulang berkas.
        $request->session()->put($this->previewKey($asramaUuid), [
            'items' => $preview['items'],
            'room_plans' => $roomPlans,
            'created_at' => now()->toDateTimeString(),
        ]);

        return view('dormitory.imports.placement-preview', [
            'dormitory' => $dormitory,
            'userId' => $userId,
            'items' => $preview['items'],
            'summary' => $preview['summary'],
            'buildings' => $reader->buildings(),
            'staff' => $reader->staff(),
        ]);
    }

    /**
     * Langkah 2: jalankan rencana yang sudah diperiksa.
     */
    public function placementApply(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->authorizedDormitory($asramaUuid);

        $plan = $request->session()->pull($this->previewKey($asramaUuid));

        if (! $plan || empty($plan['items'])) {
            return redirect()
                ->route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
                ->with('error', 'Rencana import sudah tidak berlaku. Silakan unggah ulang berkas template.');
        }

        $result = (new DormitoryPlacementImportService($dormitory))
            ->withRoomPlans($plan['room_plans'] ?? [])
            ->apply($plan['items']);

        $parts = [];
        if ($result['placed'] > 0) {
            $parts[] = $result['placed'].' santri ditempatkan';
        }
        if ($result['moved'] > 0) {
            $parts[] = $result['moved'].' santri dipindah';
        }
        if ($result['unchecked'] > 0) {
            $parts[] = $result['unchecked'].' santri dikeluarkan';
        }

        $message = $parts === []
            ? 'Tidak ada perubahan — penempatan sudah sesuai berkas.'
            : 'Import selesai: '.implode(', ', $parts).'.';

        return redirect()
            ->route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with($result['failed'] === [] ? 'success' : 'warning', $message)
            ->with('import_errors', $result['failed']);
    }

    private function previewKey(string $asramaUuid): string
    {
        return 'dormitory_placement_preview:'.$asramaUuid;
    }

    private function authorizedDormitory(string $asramaUuid): Dormitory
    {
        $user = request()->user();

        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }

        return Dormitory::findOrFail($asramaUuid);
    }
}
