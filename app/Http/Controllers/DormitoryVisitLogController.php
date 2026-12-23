<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\QuotaExceededException;
use App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
use App\Http\Requests\Dormitory\ApproveVisitLogRequest;
use App\Http\Requests\Dormitory\RejectVisitLogRequest;
use App\Http\Requests\Dormitory\StoreVisitRequest;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryDataConsent;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\DormitoryStaffAssignment;
use App\Models\DormitoryVisitLog;
use App\Models\Student;
use App\Services\Boarding\DormitoryPolicyAccess;
use App\Services\Boarding\VisitScheduleService;
use App\Services\Boarding\VisitWorkflowService;
use App\Services\Dormitory\CardPdfRenderer;
use App\Services\Dormitory\DormitoryQrAudit;
use App\Support\AsramaConfig;
use App\Support\UserJabatan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class DormitoryVisitLogController extends Controller
{
    use ValidatesDormitoryOwnership;

    public function __construct(
        private readonly VisitWorkflowService $visit,
    ) {}

    private function ensureDormitoryAccess(string $asramaUuid): void
    {
        $user = auth()->user();

        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }
    }

    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $user = auth()->user();
        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }

        $query = DormitoryVisitLog::with(['student', 'room', 'approvedBy'])
            ->where('dormitory_id', $asramaUuid);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereDate('expected_arrival_datetime', '>=', $request->start_date)
                ->whereDate('expected_arrival_datetime', '<=', $request->end_date);
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('visitor_name', 'like', "%{$q}%")
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', "%{$q}%"))
            );
        }

        $visits = $query->orderByDesc('created_at')->paginate(20)->withQueryString();

        $stats = [
            'pending' => DormitoryVisitLog::where('dormitory_id', $asramaUuid)->where('status', 'pending')->count(),
            'approved' => DormitoryVisitLog::where('dormitory_id', $asramaUuid)->where('status', 'approved')->count(),
            'arrived' => DormitoryVisitLog::where('dormitory_id', $asramaUuid)->where('status', 'arrived')->count(),
            'checked_out' => DormitoryVisitLog::where('dormitory_id', $asramaUuid)->where('status', 'checked_out')->count(),
        ];

        return view('dormitory.visits.index', compact('dormitory', 'visits', 'userId', 'stats'));
    }

    public function create(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $user = auth()->user();
        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }
        $activeYear = AcademicYear::where('is_active', true)->first();

        // Find active year — prefer the one that has residents, otherwise any active year
        $activeYear = AcademicYear::where('is_active', true)->first();
        $yearId = $activeYear?->id;

        // Build query: filter by year only if residents with that year exist
        $residentsQuery = DormitoryResident::with('student.mahroms')
            ->where('dormitory_id', $asramaUuid)
            ->where('is_active', true);

        if ($yearId) {
            $hasResidentsInYear = $residentsQuery->clone()->where('academic_year_id', $yearId)->exists();
            if ($hasResidentsInYear) {
                $residentsQuery->where('academic_year_id', $yearId);
            }
            // else: skip year filter — show all active residents in this dormitory
        }

        $residents = $residentsQuery->get();

        // flatten to students collection for the select dropdown
        $students = $residents->pluck('student')->filter()->values();

        // Santri yang sudah punya consent PDP aktif (untuk penanda di dropdown).
        $consentedStudentIds = DormitoryDataConsent::query()
            ->where('dormitory_id', $asramaUuid)
            ->whereNull('revoked_at')
            ->whereIn('student_id', $students->pluck('id')->all())
            ->pluck('student_id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $visitPolicy = $this->visit->resolvePolicyForDormitory($asramaUuid);
        $scheduleService = app(VisitScheduleService::class);
        $visitScheduleSlots = $dormitory->gender === 'putri'
            ? $scheduleService->defaultSlots('putri')
            : ($dormitory->gender === 'campuran'
                ? array_merge($scheduleService->defaultSlots('putra'), $scheduleService->defaultSlots('putri'))
                : $scheduleService->defaultSlots('putra'));

        $consentRequired = AsramaConfig::consentRequiredForDormitory($asramaUuid);

        return view('dormitory.visits.create', compact(
            'dormitory', 'students', 'userId', 'visitPolicy', 'visitScheduleSlots', 'consentedStudentIds', 'consentRequired'
        ));
    }

    /**
     * Cek kuota kunjungan keluarga per santri (JSON) — panel jatah & modal limit.
     */
    public function quotaCheck(Request $request, string $userId, string $asramaUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $data = $request->validate([
            'student_id' => 'required|string',
        ]);

        $info = app(VisitWorkflowService::class)
            ->inspectQuotaForVisit($data['student_id'], $asramaUuid);

        return response()->json($info);
    }

    public function store(StoreVisitRequest $request, string $userId, string $asramaUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $data = $request->validated();

        $this->assertDormitoryResident($asramaUuid, $data['student_id']);

        if (AsramaConfig::consentRequiredForDormitory($asramaUuid)
            && ! DormitoryDataConsent::activeFor($data['student_id'], $asramaUuid)) {
            $studentName = \App\Models\Student::whereKey($data['student_id'])->value('name') ?? 'Santri';

            return back()->withInput()->withErrors([
                'consent' => "Persetujuan data wali (PDP) belum dicatat untuk {$studentName}. Catat di halaman Detail Santri → kartu Persetujuan Data Wali.",
            ]);
        }

        if (! empty($data['room_id'])) {
            $this->assertDormitoryRoom($asramaUuid, $data['room_id']);
        }

        $student = Student::findOrFail($data['student_id']);
        $scheduleException = $request->boolean('schedule_exception');
        $data['is_special_permission'] = $request->boolean('is_special_permission') || $scheduleException;

        if ($scheduleException) {
            $data['schedule_exception_reason'] = trim((string) ($data['schedule_exception_reason'] ?? ''));
        } else {
            $schedule = app(VisitScheduleService::class)->validate(
                $student,
                $data['expected_arrival_datetime'],
                $asramaUuid,
            );

            if (! $schedule['allowed']) {
                return back()->withInput()->withErrors([
                    'expected_arrival_datetime' => $schedule['reason'] ?: 'Jadwal kunjungan tidak valid.',
                ]);
            }
        }

        // Kunjungan yang membawa/menjemput santri harus terhubung dengan izin.
        if (($data['purpose'] ?? null) === 'antar_jemput') {
            $linkedPermit = DormitoryPermit::query()
                ->where('student_id', $student->id)
                ->where('dormitory_id', $asramaUuid)
                ->whereIn('status', ['approved', 'picked_up', 'overdue'])
                ->latest('departure_datetime')
                ->first();

            if (! $linkedPermit) {
                return back()->withInput()->withErrors([
                    'purpose' => 'Kunjungan antar/jemput memerlukan izin perizinan aktif untuk santri ini.',
                ]);
            }

            $data['linked_permit_id'] = $linkedPermit->id;
        }

        // Runtime-only fields are not database columns.
        unset($data['schedule_exception'], $data['rules_acknowledged']);
        $data['rules_acknowledged_at'] = now();

        try {
            $visit = $this->visit->submit(
                data: $data,
                dormitoryId: $asramaUuid,
            );

            $autoApproved = false;
            if (! $data['is_special_permission']
                && $this->canAutoApproveRequest($request->user(), $asramaUuid)) {
                try {
                    $this->visit->approve($visit->id, $asramaUuid, 'Disetujui otomatis oleh Staf Perizinan/Staf Asrama.');
                    $autoApproved = true;
                } catch (\Throwable $e) {
                    Log::warning('Auto-approve kunjungan gagal: '.$e->getMessage());
                }
            }

            return redirect()->route('user.asrama.visits.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
                ->with('success', $autoApproved
                    ? 'Permintaan kunjungan diajukan dan langsung disetujui.'
                    : 'Permintaan kunjungan berhasil diajukan.');
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        } catch (QuotaExceededException $e) {
            \Log::warning('Kuota kunjungan habis', [
                'student_id' => $data['student_id'] ?? null,
                'dormitory' => $asramaUuid,
                'reason' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->with('error', $e->getMessage())
                ->withInput();
        } catch (\Throwable $th) {
            \Log::error($th->getMessage(), ['trace' => $th->getTraceAsString()]);

            return back()->with('error', 'Terjadi kesalahan. Silangan coba lagi.');
        }
    }

    private function canAutoApproveRequest($user, string $dormitoryId): bool
    {
        if (! $user) {
            return false;
        }

        if (method_exists($user, 'perizinanGenderScope') && $user->perizinanGenderScope() !== null) {
            return true;
        }

        if (DormitoryStaffAssignment::active()->forUser($user->id)->forDormitory($dormitoryId)->exists()) {
            return true;
        }

        return UserJabatan::hasAny($user, [
            'staf perizinan', 'staff perizinan', 'staf asrama', 'staff asrama',
            'musyrif', 'musyrifah', 'wali kamar',
        ]);
    }

    public function show(Request $request, string $userId, string $asramaUuid, string $visitUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $user = auth()->user();
        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }
        $visit = DormitoryVisitLog::with(['student', 'room', 'approvedBy', 'creator'])
            ->where('dormitory_id', $asramaUuid)
            ->findOrFail($visitUuid);

        return view('dormitory.visits.show', compact('dormitory', 'visit', 'userId'));
    }

    public function approve(ApproveVisitLogRequest $request, string $userId, string $asramaUuid, string $visitUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $visit = DormitoryVisitLog::where('dormitory_id', $asramaUuid)->findOrFail($visitUuid);
        if ($visit->is_special_permission) {
            abort_unless(
                auth()->user() && app(DormitoryPolicyAccess::class)
                    ->canApprovePermit(auth()->user(), $asramaUuid),
                403,
                'Pengecualian jadwal kunjungan harus disetujui Kepala/Wakil Asrama.'
            );
        }

        try {
            $this->visit->approve(
                visitId: $visitUuid,
                dormitoryId: $asramaUuid,
                note: $request->input('approval_note'),
            );
        } catch (QuotaExceededException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kunjungan disetujui.');
    }

    public function reject(RejectVisitLogRequest $request, string $userId, string $asramaUuid, string $visitUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $this->visit->reject(
            visitId: $visitUuid,
            dormitoryId: $asramaUuid,
            note: $request->input('reject_reason'),
        );

        return back()->with('success', 'Kunjungan ditolak.');
    }

    /**
     * AJAX endpoint: auto-match visitor to student's mahrom record.
     */
    public function findMahrom(string $userId, string $studentId): JsonResponse
    {
        // Route: {userId}/uks/visits/find-mahrom/{studentId} (tanpa {asramaUuid});
        // dulu argumen tergeser sehingga studentId kosong dan selalu 500.
        $student = Student::where('id', $studentId)->firstOrFail();

        $mahroms = $student->mahroms()
            ->where('is_active', true)
            ->select('id', 'name', 'id_number', 'relationship', 'phone')
            ->get();

        return response()->json($mahroms);
    }

    public function checkIn(Request $request, string $userId, string $asramaUuid, string $visitUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $this->visit->checkIn(
            visitId: $visitUuid,
            dormitoryId: $asramaUuid,
            note: $request->input('note'),
        );

        return back()->with('success', 'Santri berhasil dicatat keluar asrama untuk kunjungan.');
    }

    public function checkOut(Request $request, string $userId, string $asramaUuid, string $visitUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $this->visit->checkOut(
            visitId: $visitUuid,
            dormitoryId: $asramaUuid,
            note: $request->input('note'),
        );

        return back()->with('success', 'Santri berhasil dicatat kembali ke asrama.');
    }

    public function scan(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $user = auth()->user();
        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }

        $search = trim((string) $request->query('search', ''));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $period = in_array($request->query('period'), ['today', 'week', 'month', 'all'], true)
            ? $request->query('period')
            : 'today';

        // Tanggal efektif untuk masing-masing sumber data (mengikuti period, kecuali user pilih date range eksplisit)
        [$fromDate, $toDate] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $baseQuery = function () use ($asramaUuid, $search) {
            $q = DormitoryVisitLog::with(['student', 'room'])
                ->where('dormitory_id', $asramaUuid);

            if ($search !== '') {
                $q->where(function ($sq) use ($search) {
                    $sq->where('visitor_name', 'like', "%{$search}%")
                        ->orWhereHas('student', fn ($st) => $st->where('name', 'like', "%{$search}%"));
                });
            }

            return $q;
        };

        // Santri belum keluar (kunjungan disetujui, menunggu santri dipanggil)
        $approvedAwaiting = $baseQuery()
            ->where('status', 'approved')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('expected_arrival_datetime', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderBy('expected_arrival_datetime')
            ->get();

        // Santri sedang di luar asrama menemui tamu (sudah scan keluar, belum kembali)
        $arrivedAwaiting = $baseQuery()
            ->where('status', 'arrived')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('check_in_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('check_in_at')
            ->get();

        // Sudah keluar / sudah kembali ke asrama
        $returnedHome = $baseQuery()
            ->where('status', 'checked_out')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('check_out_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('check_out_at')
            ->limit(20)
            ->get();

        $recentScans = $baseQuery()
            ->whereNotNull('check_in_at')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('check_in_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('check_in_at')
            ->limit(10)
            ->get();

        $activeFilterCount = ($search !== '' ? 1 : 0) + ($period !== 'today' ? 1 : 0) + ($dateFrom ? 1 : 0) + ($dateTo ? 1 : 0);

        return view('dormitory.visits.scan', compact(
            'dormitory', 'userId', 'approvedAwaiting', 'arrivedAwaiting', 'returnedHome', 'recentScans',
            'search', 'dateFrom', 'dateTo', 'period', 'activeFilterCount'
        ));
    }

    /**
     * @return array{0:?string,1:?string}
     */
    private function resolveDateRange(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        // Kalau user pilih date range manual, pakai itu
        if ($dateFrom || $dateTo) {
            return [$dateFrom, $dateTo];
        }

        $today = now()->toDateString();

        return match ($period) {
            'today' => [$today, $today],
            'week' => [now()->subDays(6)->toDateString(), $today],
            'month' => [now()->subDays(29)->toDateString(), $today],
            'all' => [null, null],
            default => [$today, $today],
        };
    }

    /**
     * Process a QR scan. Accepts either:
     * - Full signed URL (from QR code)
     * - Visit UUID with valid signature parameters in payload
     */
    public function scanStore(Request $request, string $userId, string $asramaUuid)
    {
        $this->ensureDormitoryAccess($asramaUuid);

        $request->validate([
            'scan_url' => ['required', 'string', 'max:2048'],
        ]);

        $scanUrl = trim((string) $request->input('scan_url'));
        $audit = app(DormitoryQrAudit::class);

        // QR kartu kunjungan berisi token bertanda tangan (id::exp::hmac).
        $visit = $this->resolveVisitQrToken($scanUrl, $asramaUuid);

        // Kompatibilitas dengan QR lama berupa signed URL.
        if (! $visit && preg_match('/^https?:\/\//i', $scanUrl)) {
            $signedRequest = Request::create($scanUrl, 'GET');

            if ($signedRequest->hasValidSignature()) {
                $visitUuid = $signedRequest->query('visitUuid');
                $visit = $visitUuid
                    ? DormitoryVisitLog::where('dormitory_id', $asramaUuid)->find($visitUuid)
                    : null;
            }
        }

        if (! $visit) {
            $audit->record($request, $asramaUuid, 'scan_kunjungan', 'failed', reason: 'QR tidak valid atau kedaluwarsa.');

            return $this->scanResponse($request, 'QR kunjungan tidak valid atau sudah kedaluwarsa.', false);
        }

        // 3. Auto check-in / check-out based on status
        if ($visit->status === 'approved') {
            $this->visit->checkIn(visitId: $visit->id, dormitoryId: $asramaUuid);
            $audit->record($request, $asramaUuid, 'scan_keluar_kunjungan', 'success', visitId: $visit->id);

            return $this->scanResponse(
                $request,
                "Santri berhasil dicatat keluar asrama menemui {$visit->visitor_name}. Status: Sedang dalam Kunjungan.",
                true,
                ['visitor_name' => $visit->visitor_name, 'status' => 'arrived']
            );
        }

        if ($visit->status === 'arrived') {
            $this->visit->checkOut(visitId: $visit->id, dormitoryId: $asramaUuid);
            $audit->record($request, $asramaUuid, 'scan_kembali_kunjungan', 'success', visitId: $visit->id);

            return $this->scanResponse(
                $request,
                'Santri berhasil dicatat kembali ke asrama. Status: Kunjungan Selesai.',
                true,
                ['visitor_name' => $visit->visitor_name, 'status' => 'checked_out']
            );
        }

        if ($visit->status === 'checked_out') {
            $waktu = $visit->check_out_at?->format('d/m/Y H:i') ?? '-';
            $audit->record($request, $asramaUuid, 'scan_kunjungan', 'blocked', visitId: $visit->id, reason: 'Kunjungan sudah selesai.');

            return $this->scanResponse(
                $request,
                'KARTU KADALUARSA — kunjungan untuk santri '.($visit->student?->name ?? '-')." telah selesai pada {$waktu}. QR Code kartu kunjungan ini tidak berlaku lagi.",
                false,
                ['visitor_name' => $visit->visitor_name, 'status' => 'expired', 'checked_out_at' => $waktu]
            );
        }

        return $this->scanResponse($request, "Kunjungan berstatus '{$visit->status}' — tidak bisa di-scan saat ini.", false);
    }

    /**
     * Validasi token QR kartu kunjungan: base64(id::hmac).
     */
    private function resolveVisitQrToken(string $raw, string $asramaUuid): ?DormitoryVisitLog
    {
        $decoded = base64_decode(trim($raw), true);

        if (! $decoded || ! str_contains($decoded, '::')) {
            return null;
        }

        $parts = explode('::', $decoded);

        if (count($parts) === 2) {
            // Kompatibilitas kartu lama: id::hmac(id).
            [$visitId, $providedSignature] = $parts;
            $expectedSignature = hash_hmac('sha256', $visitId, (string) config('app.key'));
        } elseif (count($parts) === 3) {
            // Kartu baru: id::expires_at::hmac(id::expires_at).
            [$visitId, $expiresAt, $providedSignature] = $parts;

            if (! ctype_digit($expiresAt) || (int) $expiresAt < now()->getTimestamp()) {
                return null;
            }

            $expectedSignature = hash_hmac('sha256', $visitId.'::'.$expiresAt, (string) config('app.key'));
        } else {
            return null;
        }

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        return DormitoryVisitLog::where('dormitory_id', $asramaUuid)->find($visitId);
    }

    /**
     * Return JSON for AJAX scans, redirect for HTML form fallback.
     */
    private function scanResponse(Request $request, string $message, bool $success, array $data = [])
    {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(array_merge([
                'success' => $success,
                'message' => $message,
            ], $data));
        }

        return back()->with($success ? 'success' : 'error', $message)->withInput();
    }

    /**
     * Public QR verification — shows visit details if signature valid.
     */
    /**
     * Show printable visit card.
     */
    public function card(string $userId, string $asramaUuid, string $visitUuid)
    {
        // Cetak kartu kunjungan langsung PDF (58 mm), bukan preview HTML.
        return $this->cardPdf($userId, $asramaUuid, $visitUuid);
    }

    /**
     * PDF version of a single visit card.
     */
    public function cardPdf(string $userId, string $asramaUuid, string $visitUuid)
    {
        try {
            $dormitory = Dormitory::findOrFail($asramaUuid);
            $user = auth()->user();
            if ($user && ! $user->canAccessDormitory($asramaUuid)) {
                abort(403, 'Anda tidak memiliki akses ke asrama ini.');
            }
            $visit = DormitoryVisitLog::with(['student', 'room', 'approvedBy'])
                ->where('dormitory_id', $asramaUuid)
                ->findOrFail($visitUuid);

            $now = now();

            $html = view('dormitory.visits.card-pdf', compact('dormitory', 'visit', 'userId', 'now'))->render();

            // Estimasi tinggi berdasarkan jumlah baris; renderer menambah
            // tinggi dalam langkah kecil jika ternyata masih meluber.
            $estimatedHeight = 284
                + ($visit->visitor_id_number ? 14 : 0)
                + ($visit->visitor_phone ? 14 : 0)
                + ($visit->visitor_relationship ? 14 : 0)
                + ($visit->is_special_permission ? 16 : 0)
                + (mb_strlen((string) $visit->visitor_name) > 28 ? 14 : 0);

            $rendered = app(CardPdfRenderer::class)
                ->renderEstimated($html, $estimatedHeight);
            $output = $rendered['output'];
            $filename = 'kartu-kunjungan-'.($visit->visitor_name ?? $visit->id).'-'.now()->format('Ymd-His').'.pdf';

            return response($output, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Length' => strlen($output),
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating visit card PDF: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());

            return redirect()->back()->with('error', 'Gagal membuat PDF: '.$e->getMessage());
        }
    }

    public function verify(Request $request)
    {
        if (! $request->hasValidSignature()) {
            abort(401, 'Tanda tangan QR tidak valid atau sudah kadaluarsa.');
        }

        $visitUuid = $request->query('visitUuid');
        $visit = $visitUuid
            ? DormitoryVisitLog::with(['student', 'dormitory'])->find($visitUuid)
            : null;

        return view('dormitory.visits.verify', compact('visit'));
    }
}
