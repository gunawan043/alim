<?php

namespace App\Http\Controllers;

use App\Exports\MassalPickerTemplateExport;
use App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Services\Dormitory\DormitoryAudit;
use App\Services\Dormitory\MassalPickerImportService;
use App\Support\TransaksiKunci;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor penjemput untuk izin kepulangan masal: unggah → pratinjau → simpan.
 * Pratinjau tidak menulis ke database; rencana disimpan di cache 15 menit.
 */
class DormitoryMassalPickerImportController extends Controller
{
    use ValidatesDormitoryOwnership;

    // Pratinjau disimpan di cache dan salinan di storage (tidak kedaluwarsa).
    private const PLAN_TTL_DAYS = 30;

    public function __construct(private readonly MassalPickerImportService $import) {}

    public function form(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);

        $plan = $this->readPlan($dormitory->id, $userId);
        if (is_array($plan) && ! empty($plan['rows'])) {
            $plan['rows'] = collect($plan['rows'])
                ->sortBy('row')
                ->values()
                ->all();
        }

        return view('dormitory.permits.import-penjemput', [
            'dormitory' => $dormitory,
            'userId' => $userId,
            'plan' => $plan,
            'massalCount' => $this->massalPermitsQuery($dormitory->id)->count(),
            'lastImport' => Cache::get($this->lastImportKey($dormitory->id, $userId)),
        ]);
    }

    public function template(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        $academicYearId = AcademicYear::where('is_active', true)->value('id');

        $residents = DormitoryResident::with(['student.currentClassHistory.studyGroup.gradeLevel', 'room'])
            ->where('dormitory_id', $dormitory->id)
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->get()
            ->map(fn (DormitoryResident $r) => [
                'name' => (string) ($r->student?->name ?? ''),
                'class' => (string) ($r->student?->class_name ?? '-'),
                'room' => (string) ($r->room?->name ?? ''),
            ])->values();

        return (new MassalPickerTemplateExport($residents, (string) $dormitory->name))->download();
    }

    public function preview(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], [
            'file.required' => 'Pilih berkas Excel/CSV terlebih dahulu.',
            'file.mimes' => 'Berkas harus berformat .xlsx, .xls, atau .csv.',
        ]);

        $rows = $this->readSpreadsheet($request->file('file')->getRealPath());

        if ($rows === []) {
            return back()->with('error', 'Berkas kosong atau kolom tidak dikenali. Gunakan template yang disediakan.');
        }

        $academicYearId = AcademicYear::where('is_active', true)->value('id');
        $plan = $this->import->plan($rows, $dormitory->id, $academicYearId);
        $plan['academic_year_id'] = $academicYearId;
        $plan['source_rows'] = $rows;
        $plan['resolved'] = [];

        $this->writePlan($dormitory->id, $userId, $plan);

        return view('dormitory.permits.import-penjemput', [
            'dormitory' => $dormitory,
            'userId' => $userId,
            'plan' => $plan,
            'massalCount' => $this->massalPermitsQuery($dormitory->id)->count(),
        ]);
    }

    /**
     * Konfirmasi baris ragu: cocokkan ke kandidat santri (✓) atau tolak (✗).
     * Menulis ulang rencana di cache, tanpa menyimpan ke izin.
     */
    public function resolve(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        $plan = $this->readPlan($dormitory->id, $userId);

        if (! $plan) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('error', 'Pratinjau tidak ditemukan. Unggah ulang berkas.');
        }

        $data = $request->validate([
            'row' => 'required|integer',
            'decision' => 'required|in:confirm,reject,reset',
            'student_id' => 'nullable|uuid',
        ], [
            'student_id.uuid' => 'Kandidat santri tidak valid.',
        ]);

        $rowKey = (int) $data['row'];
        $resolved = $plan['resolved'] ?? [];
        $originalRows = $plan['source_rows'] ?? [];
        // Fallback: rencana lama (sebelum fitur konfirmasi) tidak menyimpan baris asli.
        if ($originalRows === [] && ! empty($plan['rows'])) {
            $originalRows = array_map(fn ($r) => [
                '_row' => $r['row'],
                'nama_santri' => $r['nama_santri'],
                'kelas_kamar' => $r['kelas_kamar'],
                'nama_penjemput' => $r['nama_penjemput'],
                'no_hp' => $r['no_hp'],
                'hubungan' => $r['hubungan'],
            ], $plan['rows']);
        }

        if ($data['decision'] === 'reset') {
            unset($resolved[$rowKey]);
        } elseif ($data['decision'] === 'reject') {
            $resolved[$rowKey] = ['_resolve' => 'reject', 'student_id' => null];
        } else {
            // Pastikan kandidat memang berasal dari saran baris ini.
            $rowPlan = collect($plan['rows'] ?? [])->firstWhere('row', $rowKey);
            $candidates = collect($rowPlan['candidates'] ?? [])->pluck('student_id')->all();
            if (! $data['student_id'] || ! in_array($data['student_id'], $candidates, true)) {
                return back()->with('error', 'Kandidat santri tidak termasuk saran untuk baris tersebut.');
            }
            $resolved[$rowKey] = ['_resolve' => 'confirm', 'student_id' => $data['student_id']];
        }

        $newPlan = $this->import->plan($originalRows, $dormitory->id, $plan['academic_year_id'] ?? null, $resolved);
        $newPlan['source_rows'] = $originalRows;
        $newPlan['resolved'] = $resolved;
        $newPlan['academic_year_id'] = $plan['academic_year_id'] ?? null;

        $this->writePlan($dormitory->id, $userId, $newPlan);

        return redirect()
            ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
            ->with('success', $data['decision'] === 'reject' ? 'Baris ditolak.' : 'Baris dikonfirmasi.');
    }

    /**
     * Batalkan impor: hapus pratinjau yang belum disimpan, dan/atau kembalikan
     * penjemput hasil impor terakhir ke nilai sebelum impor.
     */
    public function cancel(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);

        $data = $request->validate([
            'scope' => 'required|in:preview,import,all',
        ]);

        $scope = $data['scope'];
        $messages = [];

        if (in_array($scope, ['preview', 'all'], true)) {
            $this->forgetPlan($dormitory->id, $userId);
            $messages[] = 'pratinjau impor dibatalkan';
        }

        if (in_array($scope, ['import', 'all'], true)) {
            $last = Cache::get($this->lastImportKey($dormitory->id, $userId));
            if (! $last || empty($last['permit_ids'])) {
                if ($scope === 'import') {
                    return redirect()
                        ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                        ->with('error', 'Tidak ada impor terakhir yang bisa dibatalkan.');
                }
            } else {
                $result = $this->import->cancelImport($last['permit_ids'], $last['names'] ?? [], $dormitory->id);
                Cache::forget($this->lastImportKey($dormitory->id, $userId));

                $messages[] = "{$result['restored']} izin massal dikembalikan";

                // Izin massal baru hasil impor dihapus kembali.
                $deletedCreated = 0;
                foreach ($last['created_ids'] ?? [] as $cid) {
                    $permit = DormitoryPermit::where('dormitory_id', $dormitory->id)->find($cid);
                    if ($permit && ($permit->pickup_details['massal_import_created'] ?? false)) {
                        $permit->delete();
                        DormitoryAudit::log('DORMITORY_PERMIT_PICKER_IMPORT_CANCELLED', 'dormitory_permits', $cid, ['deleted_created' => true]);
                        $deletedCreated++;
                    }
                }
                if ($deletedCreated > 0) {
                    $messages[] = "{$deletedCreated} izin massal baru dihapus";
                }
                if ($result['failed'] !== []) {
                    return redirect()
                        ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                        ->with('error', 'Batal impor selesai sebagian: '.implode(', ', $messages).'. Gagal: '.implode(', ', $result['failed']));
                }
            }
        }

        // Pratinjau juga dibersihkan setelah impor yang sudah dibatalkan.
        $this->forgetPlan($dormitory->id, $userId);

        return redirect()
            ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
            ->with('success', 'Impor dibatalkan: '.implode('; ', $messages).'.');
    }

    public function store(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        // Impor banyak baris dapat berjalan lama saat database sibuk; jangan
        // memutus proses di tengah jalan karena batas waktu default.
        @set_time_limit(180);
        $plan = $this->readPlan($dormitory->id, $userId);

        if (! $plan) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('error', 'Pratinjau tidak ditemukan. Unggah ulang berkas untuk melihat hasil terbaru.');
        }

        $hasNew = collect($plan['rows'] ?? [])->contains(fn ($r) => ($r['status'] ?? '') === 'new');

        // Santri yang namanya cocok tetapi belum punya izin massal akan dibuatkan
        // izin massal baru → wajib ada pengaturan tanggal keluar & kembali.
        $settings = $request->validate([
            'permit_type' => 'nullable|string|max:50',
            'departure_datetime' => $hasNew ? 'required|date' : 'nullable|date',
            'expected_return_datetime' => $hasNew ? 'required|date|after:departure_datetime' : 'nullable|date|after:departure_datetime',
            'destination' => 'nullable|string|max:191',
            'purpose' => 'nullable|string',
            'notes' => 'nullable|string',
            'auto_approve' => 'nullable|boolean',
        ], [
            'departure_datetime.required' => 'Isi tanggal keluar untuk santri yang belum punya izin massal.',
            'expected_return_datetime.required' => 'Isi tanggal kembali untuk santri yang belum punya izin massal.',
            'expected_return_datetime.after' => 'Tanggal kembali harus setelah tanggal keluar.',
        ]);

        $settings['permit_type'] = $settings['permit_type'] ?: 'pulang';
        $settings['auto_approve'] = $request->boolean('auto_approve');

        $permitController = app(DormitoryPermitController::class);
        $createPermit = function (string $studentId) use ($permitController, $dormitory, $settings, $request) {
            return $permitController->createMassalPermitForImport(
                $studentId,
                $dormitory->id,
                $settings,
                $request->user()?->id,
            );
        };

        $result = $this->import->commit($plan['rows'], $dormitory->id, $hasNew ? $createPermit : null);

        // Hitung ulang baris yang sudah tersimpan (sebagian) agar pratinjau
        // bisa disimpan ulang tanpa membuat izin ganda bila ada yang gagal.
        $savedRows = $result['row_results'] ?? [];
        foreach ($plan['rows'] as &$r) {
            $rid = (int) ($r['row'] ?? 0);
            if (isset($savedRows[$rid])) {
                $r['status'] = 'saved';
                $r['permit_id'] = $savedRows[$rid]['permit_id'];
                $r['message'] = 'Tersimpan.';
            }
        }
        unset($r);

        $hasFailures = ! empty($result['failed']);

        // Ingat impor terakhir agar bisa dibatalkan dari halaman import.
        $names = [];
        foreach ($plan['rows'] ?? [] as $r) {
            if (in_array($r['status'] ?? '', ['ok', 'confirmed', 'saved'], true) && ! empty($r['permit_id'])) {
                $names[(string) $r['permit_id']] = (string) ($r['nama_penjemput'] ?? '');
            }
        }
        // Izin baru yang dibuat: namanya dicatat agar pembatalan bisa menghapusnya.
        $createdIds = [];
        $createdNames = [];
        foreach ($result['permit_ids'] ?? [] as $pid) {
            $permit = DormitoryPermit::find($pid);
            if ($permit && ($permit->pickup_details['massal_import_created'] ?? false)) {
                $createdIds[] = $pid;
                $createdNames[(string) $pid] = (string) ($permit->companion_name ?? '');
                $names[(string) $pid] = (string) ($permit->companion_name ?? '');
            }
        }
        if (($result['permit_ids'] ?? []) !== []) {
            Cache::put(
                $this->lastImportKey($dormitory->id, $userId),
                [
                    'permit_ids' => $result['permit_ids'] ?? [],
                    'names' => $names,
                    'created_ids' => $createdIds,
                    'created_names' => $createdNames,
                    'at' => now()->toDateTimeString(),
                ],
                now()->addHours(6)
            );
        }

        $message = "Import perizinan selesai: {$result['saved']} izin massal diproses";
        if (! empty($result['created'])) {
            $message .= " ({$result['created']} izin massal baru dibuat)";
        }
        if ($result['skipped'] > 0) {
            $message .= ", {$result['skipped']} baris dilewati";
        }
        if ($hasFailures) {
            $message .= '. Gagal diproses: '.implode(', ', $result['failed']);
        }

        // Ada baris gagal (mis. database sibuk): pratinjau ditulis ulang hanya
        // berisi baris yang belum berhasil, lalu tampilkan halaman pratinjau
        // langsung (bukan modal) agar jelas berapa tersimpan dan berapa gagal.
        if ($hasFailures) {
            $remaining = array_values(array_filter(
                $plan['rows'] ?? [],
                fn ($r) => ($r['status'] ?? '') !== 'saved'
            ));
            $plan['rows'] = $remaining;
            $plan['summary'] = [
                'total' => count($remaining),
                'ok' => collect($remaining)->where('status', 'ok')->count(),
                'new' => collect($remaining)->where('status', 'new')->count(),
                'error' => collect($remaining)->filter(fn ($r) => ! in_array($r['status'] ?? '', ['ok', 'new'], true))->count(),
                'rejected' => 0,
            ];
            $plan['retry_settings'] = $settings;
            $plan['last_store_summary'] = [
                'saved' => $result['saved'] ?? 0,
                'created' => $result['created'] ?? 0,
                'failed' => $result['failed'] ?? [],
                'locked' => $result['locked'] ?? 0,
            ];
            $this->writePlan($dormitory->id, $userId, $plan);

            return view('dormitory.permits.import-penjemput', [
                'dormitory' => $dormitory,
                'userId' => $userId,
                'plan' => $plan,
                'massalCount' => $this->massalPermitsQuery($dormitory->id)->count(),
                'lastImport' => Cache::get($this->lastImportKey($dormitory->id, $userId)),
            ]);
        }

        $this->forgetPlan($dormitory->id, $userId);

        // Baris yang dilewati (status selain ok/new) disimpan agar punya
        // tindak lanjut setelah data valid tersimpan: cocokkan data atau lewati.
        $skippedRows = [];
        foreach ($plan['rows'] ?? [] as $r) {
            if (! in_array($r['status'] ?? '', ['ok', 'new'], true)) {
                $skippedRows[] = [
                    'row' => $r['row'] ?? null,
                    'nama_santri' => $r['nama_santri'] ?? '',
                    'kelas_kamar' => $r['kelas_kamar'] ?? '',
                    'nama_penjemput' => $r['nama_penjemput'] ?? '',
                    'no_hp' => $r['no_hp'] ?? '',
                    'hubungan' => $r['hubungan'] ?? '',
                    'hubungan_key' => $r['hubungan_key'] ?? '',
                    'message' => $r['message'] ?? '',
                    'status' => 'pending',
                ];
            }
        }

        if ($skippedRows !== []) {
            $this->writeFollowUp($dormitory->id, $userId, [
                'rows' => $skippedRows,
                'academic_year_id' => $plan['academic_year_id'] ?? null,
                'at' => now()->toDateTimeString(),
            ]);

            return redirect()
                ->route('user.asrama.permits.import-penjemput.skipped', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with($result['saved'] > 0 ? 'success' : 'warning', $message.'. Data valid sudah tersimpan. Ada '.count($skippedRows).' baris dilewati yang perlu ditindaklanjuti.');
        }

        $this->forgetFollowUp($dormitory->id, $userId);

        return redirect()
            ->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
            ->with($result['saved'] > 0 ? 'success' : 'warning', $message.'.');
    }

    /**
     * Halaman tindak lanjut baris yang dilewati setelah impor.
     */
    public function skipped(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        $followUp = $this->readFollowUp($dormitory->id, $userId);

        if (! $followUp || empty($followUp['rows'])) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('success', 'Tidak ada baris dilewati yang perlu ditindaklanjuti.');
        }

        $academicYearId = $followUp['academic_year_id'] ?? AcademicYear::where('is_active', true)->value('id');

        // Santri yang bisa dipilih saat mencocokkan: penghuni aktif yang memiliki
        // izin massal aktif (belum keluar).
        $permits = DormitoryPermit::with(['student.currentClassHistory.studyGroup.gradeLevel', 'room'])
            ->where('dormitory_id', $dormitory->id)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up', 'late_return'])
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (DormitoryPermit $p) => ! $p->isMassal() || is_null($p->pickup_scanned_at))
            ->unique('student_id')
            ->values()
            ->map(fn (DormitoryPermit $p) => [
                'student_id' => $p->student_id,
                'name' => $p->student?->name ?? '—',
                'kelas' => $p->student?->class_name ?? null,
                'kamar' => $p->room?->name ?? null,
                'current_picker' => $p->companion_name,
            ])
            ->sortBy('name')
            ->values();

        return view('dormitory.permits.import-penjemput-skipped', [
            'dormitory' => $dormitory,
            'userId' => $userId,
            'followUp' => $followUp,
            'students' => $permits,
        ]);
    }

    /**
     * Tindak lanjut satu baris dilewati: cocokkan ke santri terpilih atau
     * lewati secara eksplisit.
     */
    public function followUp(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        $followUp = $this->readFollowUp($dormitory->id, $userId);

        if (! $followUp || empty($followUp['rows'])) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('success', 'Tidak ada baris dilewati yang perlu ditindaklanjuti.');
        }

        $data = $request->validate([
            'row' => 'required|integer',
            'decision' => 'required|in:match,skip',
            'student_id' => 'required_if:decision,match|nullable|uuid',
        ], [
            'student_id.required_if' => 'Pilih santri untuk dicocokkan.',
            'student_id.uuid' => 'Santri tidak valid.',
        ]);

        $rowKey = (int) $data['row'];
        $rowIdx = collect($followUp['rows'])->search(fn ($r) => (int) ($r['row'] ?? 0) === $rowKey);
        if ($rowIdx === false) {
            return back()->with('error', 'Baris tidak ditemukan pada daftar tindak lanjut.');
        }

        $row = $followUp['rows'][$rowIdx];

        if ($data['decision'] === 'skip') {
            $followUp['rows'][$rowIdx]['status'] = 'skipped';
            $followUp['rows'][$rowIdx]['message'] = 'Dilewati secara eksplisit oleh petugas.';
            $this->writeFollowUp($dormitory->id, $userId, $followUp);

            return back()->with('success', "Baris {$rowKey} ({$row['nama_santri']}) dilewati.");
        }

        try {
            $result = $this->import->applyFollowUp(
                $row,
                (string) $data['student_id'],
                $dormitory->id,
                $followUp['academic_year_id'] ?? null,
            );
        } catch (\Throwable $e) {
            Log::error('Tindak lanjut import penjemput gagal', [
                'dormitory_id' => $dormitory->id,
                'row' => $rowKey,
                'message' => $e->getMessage(),
            ]);

            return back()->with('error', TransaksiKunci::terkunci($e)
                ? 'Data sedang dipakai pengguna lain. Tunggu beberapa detik lalu coba lagi.'
                : 'Gagal mencocokkan baris. Coba lagi.');
        }

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        $followUp['rows'][$rowIdx]['status'] = 'matched';
        $followUp['rows'][$rowIdx]['matched_student_name'] = $result['name'];
        $followUp['rows'][$rowIdx]['matched_permit_id'] = $result['permit_id'];
        $followUp['rows'][$rowIdx]['message'] = $result['message'];
        $this->writeFollowUp($dormitory->id, $userId, $followUp);

        // Catat ke impor terakhir agar bisa dibatalkan juga.
        $last = Cache::get($this->lastImportKey($dormitory->id, $userId));
        if (is_array($last) && ! empty($result['permit_id'])) {
            $last['permit_ids'] = array_values(array_unique(array_merge($last['permit_ids'] ?? [], [$result['permit_id']])));
            $last['names'][(string) $result['permit_id']] = (string) ($row['nama_penjemput'] ?? '');
            Cache::put($this->lastImportKey($dormitory->id, $userId), $last, now()->addHours(6));
        }

        return back()->with('success', $result['message']);
    }

    private function followUpKey(string $dormitoryId, string $userId): string
    {
        return "asrama:picker-import-skipped:{$userId}:{$dormitoryId}";
    }

    private function followUpFile(string $dormitoryId, string $userId): string
    {
        return "picker-import/{$userId}-{$dormitoryId}-skipped.json";
    }

    private function writeFollowUp(string $dormitoryId, string $userId, array $payload): void
    {
        Cache::put($this->followUpKey($dormitoryId, $userId), $payload, now()->addDays(self::PLAN_TTL_DAYS));
        try {
            Storage::disk('local')->put($this->followUpFile($dormitoryId, $userId), json_encode($payload));
        } catch (\Throwable $e) {
        }
    }

    private function readFollowUp(string $dormitoryId, string $userId): ?array
    {
        $payload = Cache::get($this->followUpKey($dormitoryId, $userId));
        if (is_array($payload)) {
            return $payload;
        }
        try {
            $path = $this->followUpFile($dormitoryId, $userId);
            if (Storage::disk('local')->exists($path)) {
                $decoded = json_decode((string) Storage::disk('local')->get($path), true);
                if (is_array($decoded)) {
                    Cache::put($this->followUpKey($dormitoryId, $userId), $decoded, now()->addDays(self::PLAN_TTL_DAYS));

                    return $decoded;
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    private function forgetFollowUp(string $dormitoryId, string $userId): void
    {
        Cache::forget($this->followUpKey($dormitoryId, $userId));
        try {
            Storage::disk('local')->delete($this->followUpFile($dormitoryId, $userId));
        } catch (\Throwable $e) {
        }
    }

    private function enforceScope(string $asramaUuid): Dormitory
    {
        $user = auth()->user();

        if ($user && method_exists($user, 'canAccessDormitory') && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }

        return Dormitory::findOrFail($asramaUuid);
    }

    private function massalPermitsQuery(string $dormitoryId)
    {
        $academicYearId = AcademicYear::where('is_active', true)->value('id');

        return DormitoryPermit::where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up', 'late_return'])
            ->whereNull('pickup_scanned_at')
            ->where('pickup_details', 'like', '%"massal":true%');
    }

    private function planKey(string $dormitoryId, string $userId): string
    {
        return "asrama:picker-import:{$userId}:{$dormitoryId}";
    }

    private function lastImportKey(string $dormitoryId, string $userId): string
    {
        return "asrama:picker-import-last:{$userId}:{$dormitoryId}";
    }

    /**
     * Simpan rencana pratinjau: cache + berkas di storage agar tidak hilang
     * ketika cache dibersihkan (deploy / optimize:clear) atau kedaluwarsa.
     */
    private function writePlan(string $dormitoryId, string $userId, array $plan): void
    {
        Cache::put($this->planKey($dormitoryId, $userId), $plan, now()->addDays(self::PLAN_TTL_DAYS));
        try {
            Storage::disk('local')->put($this->planFile($dormitoryId, $userId), json_encode($plan));
        } catch (\Throwable $e) {
            // Salinan berkas bersifat cadangan; kegagalan menulis tidak memblokir.
        }
    }

    private function readPlan(string $dormitoryId, string $userId): ?array
    {
        $plan = Cache::get($this->planKey($dormitoryId, $userId));
        if (is_array($plan)) {
            return $plan;
        }

        try {
            $path = $this->planFile($dormitoryId, $userId);
            if (Storage::disk('local')->exists($path)) {
                $decoded = json_decode((string) Storage::disk('local')->get($path), true);
                if (is_array($decoded)) {
                    $plan = $decoded;
                    Cache::put($this->planKey($dormitoryId, $userId), $plan, now()->addDays(self::PLAN_TTL_DAYS));

                    return $plan;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan; tanpa cache/pratinjau pengguna tinggal unggah ulang.
        }

        return null;
    }

    private function forgetPlan(string $dormitoryId, string $userId): void
    {
        Cache::forget($this->planKey($dormitoryId, $userId));
        try {
            Storage::disk('local')->delete($this->planFile($dormitoryId, $userId));
        } catch (\Throwable $e) {
        }
    }

    private function planFile(string $dormitoryId, string $userId): string
    {
        return "picker-import/{$userId}-{$dormitoryId}.json";
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readSpreadsheet(string $path): array
    {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $data = $sheet->toArray(null, true, true, false);

        if ($data === [] || count($data) < 2) {
            return [];
        }

        // Cari baris judul kolom dalam 5 baris pertama (template punya baris catatan di atas).
        $headerIndex = null;
        foreach (array_slice($data, 0, 5) as $i => $line) {
            $joined = mb_strtolower(implode(' ', array_map(fn ($v) => (string) $v, $line)));
            if (str_contains($joined, 'nama') && (str_contains($joined, 'penjemput') || str_contains($joined, 'wali'))) {
                $headerIndex = $i;
                break;
            }
        }

        if ($headerIndex === null) {
            return [];
        }

        $headings = array_map(
            fn ($value) => MassalPickerImportService::normalizeHeading((string) $value),
            $data[$headerIndex]
        );

        $rows = [];
        foreach (array_slice($data, $headerIndex + 1) as $offset => $line) {
            $row = ['_row' => $headerIndex + 2 + $offset];
            $hasValue = false;
            foreach ($headings as $index => $heading) {
                if ($heading === '') {
                    continue;
                }
                $value = $line[$index] ?? null;
                if ($value !== null && trim((string) $value) !== '') {
                    $hasValue = true;
                }
                $row[$heading] = $value;
            }
            if ($hasValue) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
