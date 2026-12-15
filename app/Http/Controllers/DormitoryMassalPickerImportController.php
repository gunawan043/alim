<?php

namespace App\Http\Controllers;

use App\Exports\MassalPickerTemplateExport;
use App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Services\Dormitory\MassalPickerImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor penjemput untuk izin kepulangan masal: unggah → pratinjau → simpan.
 * Pratinjau tidak menulis ke database; rencana disimpan di cache 15 menit.
 */
class DormitoryMassalPickerImportController extends Controller
{
    use ValidatesDormitoryOwnership;

    private const PLAN_TTL_MINUTES = 15;

    public function __construct(private readonly MassalPickerImportService $import) {}

    public function form(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);

        $plan = Cache::get($this->planKey($dormitory->id, $userId));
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

        Cache::put($this->planKey($dormitory->id, $userId), $plan, now()->addMinutes(self::PLAN_TTL_MINUTES));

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
        $plan = Cache::get($this->planKey($dormitory->id, $userId));

        if (! $plan) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('error', 'Pratinjau sudah kedaluwarsa. Unggah ulang berkas.');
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

        Cache::put($this->planKey($dormitory->id, $userId), $newPlan, now()->addMinutes(self::PLAN_TTL_MINUTES));

        return redirect()
            ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
            ->with('success', $data['decision'] === 'reject' ? 'Baris ditolak.' : 'Baris dikonfirmasi.');
    }

    public function store(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceScope($asramaUuid);
        $plan = Cache::get($this->planKey($dormitory->id, $userId));

        if (! $plan) {
            return redirect()
                ->route('user.asrama.permits.import-penjemput.form', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
                ->with('error', 'Pratinjau sudah kedaluwarsa. Unggah ulang berkas untuk melihat hasil terbaru.');
        }

        $result = $this->import->commit($plan['rows'], $dormitory->id);
        Cache::forget($this->planKey($dormitory->id, $userId));

        $message = "Impor penjemput selesai: {$result['saved']} izin massal diperbarui";
        if ($result['skipped'] > 0) {
            $message .= ", {$result['skipped']} baris dilewati";
        }
        if ($result['failed'] !== []) {
            $message .= '. Gagal: '.implode(', ', $result['failed']);
        }

        return redirect()
            ->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $dormitory->id])
            ->with($result['saved'] > 0 ? 'success' : 'warning', $message.'.');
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
            ->whereIn('status', ['pending', 'approved', 'overdue', 'picked_up'])
            ->whereNull('pickup_scanned_at')
            ->where('pickup_details', 'like', '%"massal":true%');
    }

    private function planKey(string $dormitoryId, string $userId): string
    {
        return "asrama:picker-import:{$userId}:{$dormitoryId}";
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
