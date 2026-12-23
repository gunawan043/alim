<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\ActivePermitExistsException;
use App\Domain\Exceptions\QuotaExceededException;
use App\Events\Boarding\LeaveReturned;
use App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
use App\Http\Requests\Dormitory\ApprovePermitRequest;
use App\Http\Requests\Dormitory\RecordReturnRequest;
use App\Http\Requests\Dormitory\RejectPermitRequest;
use App\Http\Requests\Dormitory\StorePermitRequest;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryDataConsent;
use App\Models\DormitoryLeavePolicy;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\PermitType;
use App\Models\Student;
use App\Models\StudentBoardingStatus;
use App\Models\StudentHealthPermit;
use App\Models\StudentMahrom;
use App\Services\Boarding\DormitoryPolicyAccess;
use App\Services\Boarding\LeaveWorkflowService;
use App\Services\Boarding\StudentStatusService;
use App\Services\Boarding\VisitWorkflowService;
use App\Services\Dormitory\CardPdfRenderer;
use App\Services\Dormitory\DormitoryAudit;
use App\Services\Dormitory\DormitoryQrAudit;
use App\Services\DormitoryService;
use App\Services\Ljk\LjkQrRenderer;
use App\Services\Notifications\GuardianWhatsAppNotifier;
use App\Services\NotificationUniversalService;
use App\Support\AsramaConfig;
use App\Support\Qr\QrBranding;
use App\Support\StudentOrder;
use App\Support\TransaksiKunci;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class DormitoryPermitController extends Controller
{
    use ValidatesDormitoryOwnership;

    protected DormitoryService $service;

    public function __construct(
        DormitoryService $service,
        private readonly LeaveWorkflowService $leave,
    ) {
        $this->service = $service;
    }

    /**
     * Enforce dormitory scope for Staf Perizinan users.
     * Throws 403 if user doesn't have access to the specified dormitory.
     */
    private function enforceDormitoryScope(string $asramaUuid): Dormitory
    {
        $user = auth()->user();

        if ($user && ! $user->canAccessDormitory($asramaUuid)) {
            abort(403, 'Anda tidak memiliki akses ke asrama ini.');
        }

        return Dormitory::findOrFail($asramaUuid);
    }

    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = DormitoryPermit::with(['student', 'room', 'mahrom', 'approvedBy'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id);

        // Token-based direct lookup (QR scan search from index)
        if ($request->filled('token')) {
            $permit = DormitoryPermit::with(['student', 'room', 'approvedBy'])
                ->where('dormitory_id', $asramaUuid)
                ->where('scan_token', trim((string) $request->token))
                ->first();

            if ($permit) {
                return redirect()->route('user.asrama.permits.show', [
                    'userId' => $userId,
                    'asramaUuid' => $asramaUuid,
                    'permitUuid' => $permit->id,
                ])->with('token_found', 'Izin ditemukan untuk token!');
            }

            return back()->with('token_error', 'Token tidak valid atau izin tidak ditemukan di asrama ini.');
        }

        if ($request->filled('status')) {
            if ($request->status === 'awaiting_return') {
                $query->whereIn('status', ['picked_up', 'overdue', 'late_return']);
            } else {
                $query->where('status', $request->status);
            }
        }

        if ($request->filled('permit_type')) {
            $query->where('permit_type', $request->permit_type);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('departure_datetime', [$request->start_date, $request->end_date]);
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('destination', 'like', "%{$q}%")
                ->orWhere('purpose', 'like', "%{$q}%")
                ->orWhereHas('student', fn ($st) => $st
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('nisn', 'like', "%{$q}%"))
            );
        }

        $permits = $query->orderByDesc('created_at')->paginate(20)->withQueryString();

        $stats = [
            'pending' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'pending')->count(),
            'approved' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'approved')->count(),
            'picked_up' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'picked_up')->count(),
            'returned' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'returned')->count(),
            'rejected' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'rejected')->count(),
            'overdue' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', 'overdue')->count(),
            'late_return' => DormitoryPermit::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('status', DormitoryPermit::STATUS_LATE_RETURN)->count(),
        ];

        // Residents for dropdown & quota view
        $residents = DormitoryResident::with('student.mahroms')
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->orderBy('room_id')
            ->get();

        // Quota information
        $quotaInfo = null;
        if ($dormitory->policy) {
            $pol = is_string($dormitory->policy) ? json_decode($dormitory->policy, true) : $dormitory->policy;
            if (! empty($pol['leave'])) {
                $quotaInfo = $pol['leave'];
            }
        }

        // Kuota kunjungan keluarga per santri (kebijakan boarding) — panel jatah.
        $visitQuotaInfo = null;
        if ($request->filled('quota_student')) {
            $visitQuotaInfo = app(VisitWorkflowService::class)
                ->inspectQuotaForVisit($request->quota_student, $asramaUuid);
        }

        // Ringkasan policy per permit type (untuk badge di header index)
        $policies = DormitoryLeavePolicy::where('dormitory_id', $asramaUuid)
            ->get()
            ->keyBy('permit_type');

        $permitTypes = PermitType::orderBy('sort_order')->orderBy('label')->get();

        // Izin yang baru dibuat dari form kepulangan masal → tampilkan tombol cetak kartu.
        $massalCreatedIds = (array) session('massal_created_ids', []);

        return view('dormitory.permits.index', compact(
            'massalCreatedIds',
            'dormitory', 'permits', 'userId', 'stats', 'activeYear',
            'residents', 'quotaInfo', 'policies', 'visitQuotaInfo', 'permitTypes'
        ));
    }

    public function create(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        // Ambil resident aktif yang sudah menempati kamar. Santri yang sudah
        // ditarik dari kamar (room_id null) belum punya kamar/wali kamar,
        // jadi tidak boleh muncul di form izin.
        $residents = DormitoryResident::with('student.mahroms')
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->whereNotNull('room_id')
            ->orderBy('room_id')
            ->get();

        // Peta izin aktif per-student untuk banner "Santri masih izin" di form create.
        // Key: student_id. Hanya yg status pending/approved/picked_up/overdue.
        $activePermits = DormitoryPermit::where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->whereIn('status', ['pending', 'approved', 'picked_up', 'overdue', 'late_return'])
            ->orderByDesc('departure_datetime')
            ->get()
            ->keyBy('student_id');

        // Daftar kategori izin khusus (dari PermitType.category='special') — untuk label field di view
        $specialPermitTypes = LeaveWorkflowService::getSpecialPermitTypes();

        // Hanya jenis izin aktif di master dan tidak dinonaktifkan untuk asrama ini.
        $disabledCodes = DormitoryLeavePolicy::where('dormitory_id', $asramaUuid)
            ->where('is_enabled', false)
            ->pluck('permit_type')
            ->all();

        $permitTypes = PermitType::active()
            ->ordered()
            ->when($disabledCodes !== [], fn ($query) => $query->whereNotIn('code', $disabledCodes))
            ->get();

        $consentRequired = AsramaConfig::consentRequiredForDormitory($asramaUuid);

        return view('dormitory.permits.create', compact(
            'dormitory', 'residents', 'userId', 'activeYear',
            'activePermits', 'specialPermitTypes', 'permitTypes', 'consentRequired'
        ));
    }

    public function store(StorePermitRequest $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $data = $request->validated();

        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('dormitory/permits', 'public');
        }
        unset($data['document']);

        // Pastikan santri benar-benar penghuni asrama ini.
        $this->assertDormitoryResident($asramaUuid, $data['student_id'], $activeYear->id);

        if (AsramaConfig::consentRequiredForDormitory($asramaUuid)
            && ! $request->boolean('is_emergency')
            && ! DormitoryDataConsent::activeFor($data['student_id'], $asramaUuid)) {
            $studentName = Student::whereKey($data['student_id'])->value('name') ?? 'Santri';

            return back()->withInput()->withErrors([
                'consent' => "Persetujuan data wali (PDP) belum dicatat untuk {$studentName}.",
            ]);
        }

        // Jika permit_type = sakit, wajib ada StudentHealthPermit yg sudah approved
        if ($data['permit_type'] === 'sakit') {
            $healthPermit = StudentHealthPermit::where('student_id', $data['student_id'])
                ->where('status', 'approved')
                ->where('dormitory_id', $asramaUuid)
                ->whereDate('start_date', '<=', $data['departure_datetime'])
                ->whereDate('end_date', '>=', $data['departure_datetime'])
                ->first();

            if (! $healthPermit) {
                return back()->withInput()->withErrors([
                    'permit_type' => 'Izin sakit hanya bisa diajukan jika ada keterangan sakit dari UKS yang sudah disetujui.',
                ]);
            }
        }

        // Submit through the workflow service — it handles policy check,
        // rules engine, timeline, and quota update atomically.
        try {
            $permit = $this->leave->submit(
                data: $data,
                dormitoryId: $asramaUuid,
                activeYearId: $activeYear->id,
            );
        } catch (QuotaExceededException $e) {
            $message = $e->getMessage();

            // Make the error message more user-friendly for common cases
            if (str_contains($message, 'pulang')) {
                $message = 'Santri sudah mencapai kuota izin pulang untuk periode ini. Anda tidak bisa mengajukan izin pulang lagi sampai periode baru dimulai (bulannya berikutnya).';
            } elseif (strpos($message, 'Kuota telah mencapai batas maksimum') !== false) {
                $message = 'Kuota izin telah mencapai batas maksimum. Silakan ajukan special permission jika sangat mendesak.';
            }

            \Log::warning('Kuota izin habis', [
                'student_id' => $data['student_id'] ?? null,
                'dormitory' => $asramaUuid,
                'reason' => $message,
            ]);

            return back()->withInput()->withErrors([
                'quota' => $message,
            ]);
        } catch (ActivePermitExistsException $e) {
            \Log::warning('Pengajuan izin ditolak — ada izin aktif', [
                'student_id' => $data['student_id'] ?? null,
                'dormitory' => $asramaUuid,
                'existing' => $e->details,
                'reason' => $e->getMessage(),
            ]);

            return back()->withInput()->withErrors([
                'student_id' => $e->getMessage(),
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors([
                'permit_type' => $e->getMessage(),
            ]);
        }

        return redirect()->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with('success', $permit->status === 'approved'
                ? 'Permintaan izin diajukan dan langsung disetujui sesuai pengaturan asrama.'
                : 'Permintaan izin berhasil diajukan.');
    }

    /**
     * Ubah tanggal/jam kembali untuk banyak izin sekaligus (kepulangan masal).
     */
    public function bulkUpdateReturn(Request $request, string $userId, string $asramaUuid)
    {
        $this->enforceDormitoryScope($asramaUuid);

        $data = $request->validate([
            'permit_ids' => 'required|array|min:1',
            'permit_ids.*' => 'uuid',
            'expected_return_datetime' => 'required|date',
        ], [
            'permit_ids.required' => 'Pilih minimal satu izin.',
            'expected_return_datetime.required' => 'Tanggal dan jam kembali wajib diisi.',
        ]);

        $returnAt = CarbonImmutable::parse($data['expected_return_datetime']);
        $permits = DormitoryPermit::with('student')
            ->where('dormitory_id', $asramaUuid)
            ->whereIn('id', $data['permit_ids'])
            ->whereIn('status', [
                DormitoryPermit::STATUS_PENDING,
                DormitoryPermit::STATUS_APPROVED,
                DormitoryPermit::STATUS_PICKED_UP,
                DormitoryPermit::STATUS_OVERDUE,
            ])
            ->get();

        $updated = 0;
        $skipped = [];

        foreach ($permits as $permit) {
            if ($permit->departure_datetime && ! $returnAt->greaterThan($permit->departure_datetime)) {
                $skipped[] = $permit->student?->name ?? $permit->id;

                continue;
            }

            // Reset penghitung pengingat agar jadwal baru dihitung ulang.
            $permit->forceFill([
                'expected_return_datetime' => $returnAt,
                'overdue_notified_count' => 0,
                'overdue_notified_at' => null,
                'return_reminder_sent_at' => null,
            ])->save();

            $updated++;
        }

        $message = "Tanggal kembali {$updated} izin berhasil diperbarui.";
        if ($skipped !== []) {
            $message .= ' Dilewati (tanggal kembali tidak valid): '.implode(', ', $skipped).'.';
        }

        return back()->with($updated > 0 ? 'success' : 'error', $message);
    }

    /**
     * Form kepulangan masal: buat izin untuk banyak santri dalam satu kali isi.
     */
    public function massalCreate(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $activePermitStudentIds = DormitoryPermit::where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->whereIn('status', ['pending', 'approved', 'picked_up', 'overdue', 'late_return'])
            ->pluck('student_id')
            ->all();

        $residents = DormitoryResident::with(['student', 'room'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->whereNotNull('room_id')
            ->whereNotIn('student_id', $activePermitStudentIds)
            ->get();

        $residents = StudentOrder::sortCollection(
            $residents,
            fn ($r) => $r->student,
            StudentOrder::resolve(request(), request()->attributes->get('schoolContextId'))
        );

        $permitTypes = PermitType::active()->ordered()->get();

        return view('dormitory.permits.massal', [
            'dormitory' => $dormitory,
            'residents' => $residents,
            'permitTypes' => $permitTypes,
            'userId' => $userId,
            'activeYear' => $activeYear,
            'excludedCount' => count($activePermitStudentIds),
        ]);
    }

    /**
     * Simpan kepulangan masal — satu tanggal kembali untuk semua santri terpilih.
     */
    public function massalStore(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $data = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'permit_type' => 'required|string|max:50',
            'departure_datetime' => 'required|date',
            'expected_return_datetime' => 'nullable|date|after:departure_datetime',
            'destination' => 'nullable|string|max:191',
            'purpose' => 'nullable|string',
            'guardian_consent_confirmed' => 'required|accepted',
            'auto_approve' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ], [
            'student_ids.required' => 'Pilih minimal satu santri.',
            'guardian_consent_confirmed.accepted' => 'Persetujuan orang tua/wali wajib dicatat untuk kepulangan masal.',
        ]);

        $returnAt = filled($data['expected_return_datetime'] ?? null)
            ? CarbonImmutable::parse($data['expected_return_datetime'])
            : CarbonImmutable::parse($data['departure_datetime'])
                ->addHours((int) config('asrama.monthly_return_hours', 24));

        $residentIds = DormitoryResident::where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear->id)
            ->where('is_active', true)
            ->whereIn('student_id', $data['student_ids'])
            ->pluck('student_id')
            ->all();

        $autoApprove = $request->boolean('auto_approve');
        $created = 0;
        $createdIds = [];
        $skipped = [];

        $mahromsByStudent = StudentMahrom::whereIn('student_id', $data['student_ids'])
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get()
            ->groupBy('student_id');

        foreach ($data['student_ids'] as $studentId) {
            if (! in_array($studentId, $residentIds, true)) {
                $skipped[] = 'Bukan penghuni aktif asrama';

                continue;
            }

            if (AsramaConfig::consentRequiredForDormitory($asramaUuid)
                && ! DormitoryDataConsent::activeFor($studentId, $asramaUuid)) {
                $skipped[] = (Student::whereKey($studentId)->value('name') ?? $studentId).' (PDP belum dicatat)';

                continue;
            }

            // Penjemput otomatis: mahrom/wali terdaftar (utama lebih dulu).
            $mahrom = $mahromsByStudent->get($studentId)?->first();

            try {
                $permit = $this->leave->submit(
                    data: [
                        'student_id' => $studentId,
                        'room_id' => DormitoryResident::where('student_id', $studentId)
                            ->where('dormitory_id', $asramaUuid)
                            ->where('is_active', true)
                            ->value('room_id'),
                        'permit_type' => $data['permit_type'],
                        'destination' => $data['destination'] ?? null,
                        'purpose' => $data['purpose'] ?? null,
                        'departure_datetime' => $data['departure_datetime'],
                        'expected_return_datetime' => $returnAt->format('Y-m-d H:i:s'),
                        'guardian_consent_confirmed' => true,
                        'guardian_approval_channel' => 'manual',
                        'created_by' => $request->user()?->id,
                        // Mahrom terdaftar → penjemput otomatis terisi & terverifikasi.
                        'mahrom_id' => $mahrom?->id,
                        'companion_name' => $mahrom?->name,
                        'companion_relation' => $mahrom?->relationship_text,
                        'companion_phone' => $mahrom?->phone,
                        'companion_is_mahrom' => $mahrom !== null,
                        'is_massal' => true,
                    ],
                    dormitoryId: $asramaUuid,
                    activeYearId: $activeYear->id,
                );

                // Tandai sebagai izin massal. Penjemput sudah diisi dari mahrom
                // terdaftar; bila belum ada mahrom, petugas dapat melengkapinya
                // saat scan keluar.
                $permit->forceFill([
                    'pickup_details' => array_merge($permit->pickup_details ?? [], [
                        'massal' => true,
                        'massal_notes' => $data['notes'] ?? null,
                        'massal_picker_source' => $mahrom ? 'mahrom' : 'scan',
                    ]),
                ])->save();

                if ($mahrom) {
                    $permit->forceFill([
                        'pickup_authorization_status' => 'approved',
                        'pickup_authorization_note' => 'Penjemput otomatis dari mahrom terdaftar: '.$mahrom->name.' ('.$mahrom->relationship_text.').',
                    ])->save();
                }

                if ($autoApprove && $permit->status === DormitoryPermit::STATUS_PENDING) {
                    $this->leave->approve($permit->id, $asramaUuid, 'Disetujui otomatis (izin massal).');
                }

                $createdIds[] = $permit->id;
                $created++;
            } catch (QuotaExceededException|ActivePermitExistsException|\InvalidArgumentException $e) {
                $skipped[] = (Student::whereKey($studentId)->value('name') ?? $studentId).' ('.$e->getMessage().')';
            }
        }

        $message = "{$created} izin kepulangan masal berhasil dibuat.";
        if ($skipped !== []) {
            $message .= ' '.count($skipped).' santri dilewati.';
        }

        return redirect()
            ->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with($created > 0 ? 'success' : 'error', $message)
            ->with('massal_skipped', $skipped)
            ->with('massal_created_ids', $createdIds);
    }

    /**
     * Buat satu izin massal baru untuk santri (dipakai Import Penjemput bila
     * santri cocok nama tetapi belum punya izin massal aktif).
     */
    public function createMassalPermitForImport(
        string $studentId,
        string $dormitoryId,
        array $settings,
        ?string $createdBy = null,
    ): DormitoryPermit {
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $resident = DormitoryResident::where('student_id', $studentId)
            ->where('dormitory_id', $dormitoryId)
            ->where('academic_year_id', $activeYear->id)
            ->where('is_active', true)
            ->first();

        if (! $resident) {
            throw new \InvalidArgumentException('Bukan penghuni aktif asrama');
        }

        if (AsramaConfig::consentRequiredForDormitory($dormitoryId)
            && ! DormitoryDataConsent::activeFor($studentId, $dormitoryId)) {
            throw new \InvalidArgumentException('PDP belum dicatat');
        }

        $mahroms = StudentMahrom::where('student_id', $studentId)
            ->where('is_active', true)
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get();

        $mahrom = $mahroms->first();
        $departure = CarbonImmutable::parse($settings['departure_datetime']);
        $returnAt = CarbonImmutable::parse($settings['expected_return_datetime']);

        $permit = $this->leave->submit(
            data: [
                'student_id' => $studentId,
                'room_id' => $resident->room_id,
                'permit_type' => $settings['permit_type'] ?? 'pulang',
                'destination' => $settings['destination'] ?? null,
                'purpose' => $settings['purpose'] ?? null,
                'departure_datetime' => $departure->format('Y-m-d H:i:s'),
                'expected_return_datetime' => $returnAt->format('Y-m-d H:i:s'),
                'guardian_consent_confirmed' => true,
                'guardian_approval_channel' => 'manual',
                'created_by' => $createdBy,
                'mahrom_id' => $mahrom?->id,
                'companion_name' => $mahrom?->name,
                'companion_relation' => $mahrom?->relationship_text,
                'companion_phone' => $mahrom?->phone,
                'companion_is_mahrom' => $mahrom !== null,
                'is_massal' => true,
            ],
            dormitoryId: $dormitoryId,
            activeYearId: $activeYear->id,
        );

        $permit->forceFill([
            'pickup_details' => array_merge($permit->pickup_details ?? [], [
                'massal' => true,
                'massal_notes' => $settings['notes'] ?? null,
                'massal_picker_source' => $mahrom ? 'mahrom' : 'scan',
                'massal_import_created' => true,
            ]),
        ])->save();

        if ($mahrom) {
            $permit->forceFill([
                'pickup_authorization_status' => 'approved',
                'pickup_authorization_note' => 'Penjemput otomatis dari mahrom terdaftar: '.$mahrom->name.' ('.$mahrom->relationship_text.').',
            ])->save();
        }

        if (! empty($settings['auto_approve']) && $permit->status === DormitoryPermit::STATUS_PENDING) {
            $this->leave->approve($permit->id, $dormitoryId, 'Disetujui otomatis (izin massal).');
        }

        return $permit->refresh();
    }

    public function show(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);

        $permit = DormitoryPermit::with(['student.currentClassHistory', 'room', 'mahrom', 'approvedBy'])
            ->where('dormitory_id', $asramaUuid)
            ->findOrFail($permitUuid);

        $canAuthorizePickup = app(DormitoryPolicyAccess::class)
            ->canManageQuota(auth()->user(), $asramaUuid);
        $canApprovePermit = app(DormitoryPolicyAccess::class)
            ->canApprovePermit(auth()->user(), $asramaUuid);

        return view('dormitory.permits.show', compact('dormitory', 'permit', 'userId', 'canAuthorizePickup', 'canApprovePermit'));
    }

    /** Generate QR image for a permit (public, no auth required). */
    public function qrImage(string $userId, string $asramaUuid, string $permitUuid): Response
    {
        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)
            ->findOrFail($permitUuid);

        // Ensure scan token exists
        if (! $permit->scan_token) {
            $permit->getOrCreateScanToken();
        }

        $qrImage = LjkQrRenderer::png(json_encode($permit->qrPayload()), 520, 5, 'Q', QrBranding::logoPath(), QrBranding::ratio());

        return response($qrImage, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function approve(ApprovePermitRequest $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $this->authorizePermitApprover($asramaUuid);
        $data = $request->validated();

        // If admin changed the permit_type at approval time, persist that first.
        if (! empty($data['permit_type'])) {
            $permit = DormitoryPermit::find($permitUuid);
            if ($permit && $permit->status === 'pending' && $permit->permit_type !== $data['permit_type']) {
                $permit->permit_type = $data['permit_type'];
                $permit->save();
            }
        }

        // Delegate to the workflow service. It re-runs the rules engine,
        // transitions the student status to ON_LEAVE, and emits the timeline event.
        try {
            $this->leave->approve(
                permitId: $permitUuid,
                dormitoryId: $asramaUuid,
                note: $data['approval_note'] ?? null,
            );
        } catch (QuotaExceededException $e) {
            return back()->with('error', $e->getMessage());
        }

        DormitoryAudit::log('DORMITORY_PERMIT_APPROVED', 'dormitory_permits', $permitUuid);

        // Tahap 3: izin pulang mengisi kehadiran harian/mapel otomatis (status: izin).
        // Event LeaveApproved sudah di-dispatch oleh LeaveWorkflowService (hindari ganda).
        $approvedPermit = DormitoryPermit::with('student')->where('id', $permitUuid)->first();

        // Notifikasi IN-APP petugas asrama: izin disetujui (izin massal tidak dikabari).
        try {
            if ($approvedPermit && $approvedPermit->student) {
                app(NotificationUniversalService::class)->notifyDormitoryStaff($asramaUuid, [
                    'module' => 'dormitory',
                    'reference_type' => 'dormitory_permit',
                    'reference_id' => $approvedPermit->id,
                    'type' => 'success',
                    'action' => 'permit_approved',
                    'title' => 'Izin disetujui: '.$approvedPermit->student->name,
                    'message' => 'Izin '.($approvedPermit->permit_type ?? '-').' disetujui. Berangkat '
                        .($approvedPermit->departure_datetime?->format('d/m/Y H:i') ?? '-').'.',
                    'priority' => 'medium',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Notif asrama approve gagal: '.$e->getMessage());
        }

        return back()->with('success', 'Izin berhasil disetujui dan notifikasi ke wali telah dikirim.');
    }

    public function reject(RejectPermitRequest $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $this->authorizePermitApprover($asramaUuid);

        // Notifikasi IN-APP petugas asrama: izin ditolak (izin massal tidak dikabari).
        try {
            $rejectedPermitForStaff = DormitoryPermit::with('student')->where('id', $permitUuid)->first();
            if ($rejectedPermitForStaff && $rejectedPermitForStaff->student) {
                app(NotificationUniversalService::class)->notifyDormitoryStaff($asramaUuid, [
                    'module' => 'dormitory',
                    'reference_type' => 'dormitory_permit',
                    'reference_id' => $rejectedPermitForStaff->id,
                    'type' => 'warning',
                    'action' => 'permit_rejected',
                    'title' => 'Izin ditolak: '.$rejectedPermitForStaff->student->name,
                    'message' => 'Pengajuan izin '.($rejectedPermitForStaff->permit_type ?? '-').' tidak disetujui.',
                    'priority' => 'medium',
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Notif asrama reject gagal: '.$e->getMessage());
        }

        $data = $request->validated();

        $this->leave->reject(
            permitId: $permitUuid,
            dormitoryId: $asramaUuid,
            note: $data['approval_note'] ?? null,
        );

        DormitoryAudit::log('DORMITORY_PERMIT_REJECTED', 'dormitory_permits', $permitUuid);

        return back()->with('success', 'Izin ditolak.');
    }

    private function authorizePermitApprover(string $asramaUuid): void
    {
        $user = auth()->user();

        abort_unless(
            $user && app(DormitoryPolicyAccess::class)
                ->canApprovePermit($user, $asramaUuid),
            403,
            'Hanya Kepala/Wakil Asrama yang dapat menyetujui izin khusus.'
        );
    }

    /**
     * Verifikasi penjemput di luar mahrom oleh Kepala/Wakil Asrama.
     */
    public function authorizePickup(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $user = auth()->user();

        abort_unless(
            $user && app(DormitoryPolicyAccess::class)
                ->canManageQuota($user, $asramaUuid),
            403,
            'Hanya Kepala/Wakil Asrama yang dapat memverifikasi penjemput.'
        );

        $data = $request->validate([
            'pickup_authorization_status' => 'required|in:approved,rejected',
            'pickup_authorization_note' => 'nullable|string|max:500',
        ]);

        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)->findOrFail($permitUuid);

        if (! in_array($permit->status, ['approved', 'overdue'], true)) {
            return back()->with('error', 'Verifikasi penjemput hanya dapat dilakukan saat izin belum keluar.');
        }

        $permit->pickup_authorization_status = $data['pickup_authorization_status'];
        $permit->pickup_authorization_note = $data['pickup_authorization_note'] ?? null;
        $permit->pickup_authorized_by = $user->id;
        $permit->pickup_authorized_at = now();

        if ($data['pickup_authorization_status'] === 'approved') {
            if ($permit->scan_token_revoked_at) {
                $permit->scan_token_revoked_at = null;
                $permit->scan_token_expires_at = $permit->defaultScanTokenExpiry();
            }
            $permit->save();

            return back()->with('success', 'Penjemput disetujui. Kartu izin dapat digunakan untuk scan keluar.');
        }

        $permit->save();
        $permit->revokeScanToken('Penjemput ditolak oleh pengasuh.');

        return back()->with('success', 'Penjemput ditolak. QR lama dicabut; ajukan penjemput baru jika diperlukan.');
    }

    /**
     * Cabut QR kartu secara manual (kartu hilang/difoto pihak lain).
     */
    public function revokeCard(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $this->authorizeCardManager($asramaUuid);
        $data = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)->findOrFail($permitUuid);

        $permit->revokeScanToken('QR dicabut manual oleh '.auth()->user()?->name.' pada '.now()->format('d/m/Y H:i').'. Alasan: '.$data['reason']);

        DormitoryAudit::log('DORMITORY_PERMIT_QR_REVOKED', 'dormitory_permits', $permit->id);

        return back()->with('success', 'QR kartu izin berhasil dicabut. Kartu lama tidak dapat digunakan lagi.');
    }

    /**
     * Buat token QR baru untuk kartu izin.
     */
    public function regenerateCard(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $this->authorizeCardManager($asramaUuid);
        $dormitory = $this->enforceDormitoryScope($asramaUuid);
        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)->findOrFail($permitUuid);

        $permit->forceRegenerateScanToken();

        DormitoryAudit::log('DORMITORY_PERMIT_QR_REGENERATED', 'dormitory_permits', $permit->id);

        return back()->with('success', 'QR kartu izin berhasil dibuat ulang. Silakan cetak ulang kartu.');
    }

    private function authorizeCardManager(string $asramaUuid): void
    {
        abort_unless(
            auth()->user() && app(DormitoryPolicyAccess::class)
                ->canManageQuota(auth()->user(), $asramaUuid),
            403,
            'Hanya Kepala/Wakil Asrama yang dapat mencabut atau membuat ulang QR kartu.'
        );
    }

    /**
     * AJAX endpoint: hitung sisa kuota jika izin disetujui.
     * Mengembalikan informasi used / quota / over-quota untuk modal UI.
     */
    public function inspectQuota(Request $request, string $userId, string $asramaUuid)
    {
        $data = $request->validate([
            'student_id' => 'required|string',
            'permit_type' => 'required|string',
            'departure_datetime' => 'required|date',
        ]);

        $permitType = $data['permit_type'];
        $isSpecial = in_array($permitType, LeaveWorkflowService::getSpecialPermitTypes(), true);
        $departure = CarbonImmutable::parse($data['departure_datetime']);

        $info = $this->leave->inspectQuotaForPermit(
            studentId: $data['student_id'],
            dormitoryId: $asramaUuid,
            permitType: $permitType,
            departure: $departure,
            isSpecial: $isSpecial,
        );

        return response()->json([
            'permit_type' => $permitType,
            'is_special' => $isSpecial,
            'used' => $info['used'],
            'quota' => $info['quota'],
            'over' => $info['over'],
            'period' => $info['period'],
            'remaining' => $info['quota'] !== null ? max(0, (int) $info['quota'] - (int) $info['used']) : null,
            'period_label_id' => match ($info['period']) {
                'month' => 'bulan ini',
                'semester' => 'semester ini',
                'year' => 'tahun ini',
                'week' => 'minggu ini',
                default => 'periode ini',
            },
        ]);
    }

    public function returnRecord(RecordReturnRequest $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $data = $request->validated();
        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)->findOrFail($permitUuid);

        $isLate = $permit->expected_return_datetime
            && CarbonImmutable::parse($data['actual_return_datetime'])->greaterThan($permit->expected_return_datetime);

        if ($isLate && blank($data['late_return_reason'] ?? null)) {
            return back()->withInput()->withErrors([
                'late_return_reason' => 'Alasan keterlambatan wajib diisi karena melewati waktu izin.',
            ]);
        }

        $this->leave->recordReturn(
            permitId: $permitUuid,
            dormitoryId: $asramaUuid,
            actualReturnDatetime: $data['actual_return_datetime'],
        );

        // Tahap 3: kepulangan asrama → kehadiran kembali "hadir".
        $returnedPermit = DormitoryPermit::with('student')->where('id', $permitUuid)->first();
        if ($returnedPermit && $returnedPermit->student) {
            LeaveReturned::dispatch($returnedPermit, $returnedPermit->student, null);
        }

        $isLate = $permit->expected_return_datetime
            && CarbonImmutable::parse($data['actual_return_datetime'])->greaterThan($permit->expected_return_datetime);

        $permit->update([
            'card_status' => 'returned',
            'card_returned_at' => now(),
            'card_returned_by' => auth()->id(),
            'return_checklist' => [
                'card_returned' => true,
                'inspection_done' => true,
                'notes' => $data['return_notes'] ?? null,
            ],
            'late_return_reason' => $isLate ? ($data['late_return_reason'] ?? null) : null,
            'late_return_confirmed_by' => $isLate ? auth()->id() : null,
            'late_return_confirmed_at' => $isLate ? now() : null,
        ]);

        return back()->with('success', 'Kedatangan santri berhasil dicatat.');
    }

    public function issueCard(string $userId, string $asramaUuid, string $permitUuid)
    {
        $this->authorizeCardManager($asramaUuid);

        $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)->findOrFail($permitUuid);

        if (! in_array($permit->status, ['approved', 'overdue', 'picked_up', 'late_return'], true)) {
            return back()->with('error', 'Kartu hanya dapat diserahkan untuk izin yang sudah disetujui.');
        }

        $permit->update([
            'card_issued_at' => now(),
            'card_issued_by' => auth()->id(),
            'card_status' => 'issued',
        ]);

        return back()->with('success', 'Kartu izin ditandai sudah diserahkan kepada santri/penjemput.');
    }

    /**
     * Print view for a single permit card with QR code.
     */
    public function card(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        // Cetak kartu izin langsung PDF (58 mm), bukan preview HTML.
        return $this->cardPdf($request, $userId, $asramaUuid, $permitUuid);
    }

    /**
     * Bulk print view for all approved permits.
     */
    public function bulkCard(Request $request, string $userId, string $asramaUuid)
    {
        // Cetak kartu langsung PDF; halaman preview HTML tidak dipakai lagi.
        return $this->bulkCardPdf($request, $userId, $asramaUuid);
    }

    /**
     * PDF version of a single permit card.
     */
    public function cardPdf(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        try {
            $dormitory = $this->enforceDormitoryScope($asramaUuid);
            $permit = DormitoryPermit::with([
                'student',
                'student.currentClassHistory.studyGroup.gradeLevel',
                'room',
            ])
                ->where('dormitory_id', $asramaUuid)
                ->findOrFail($permitUuid);

            if (in_array($permit->status, ['rejected'], true)) {
                return redirect()->route('user.asrama.permits.show', [
                    'userId' => $userId,
                    'asramaUuid' => $asramaUuid,
                    'permitUuid' => $permit->id,
                ])->with('warning', 'Kartu hanya dapat dicetak untuk izin yang telah aktif.');
            }

            $now = now();

            $html = view('dormitory.permits.card-pdf', compact('dormitory', 'permit', 'userId', 'now'))->render();

            // Estimasi tinggi berdasarkan jumlah baris; renderer menambah
            // tinggi dalam langkah kecil jika ternyata masih meluber.
            $estimatedHeight = 313
                + (($permit->companion_relation || $permit->companion_phone) ? 24 : 0)
                + (in_array($permit->status, ['pending', 'rejected'], true) ? 20 : 0)
                + ($permit->status === 'pending' ? 12 : 0)
                + ($permit->is_emergency ? 16 : 0)
                + (mb_strlen((string) $permit->destination) > 30 ? 14 : 0);

            $rendered = app(CardPdfRenderer::class)
                ->renderEstimated($html, $estimatedHeight);
            $output = $rendered['output'];
            $filename = 'kartu-izin-'.($permit->student?->name ?? $permit->id).'-'.now()->format('Ymd-His').'.pdf';

            return response($output, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Length' => strlen($output),
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating permit card PDF: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());

            return redirect()->back()->with('error', 'Gagal membuat PDF: '.$e->getMessage());
        }
    }

    /**
     * PDF version of bulk permit cards.
     */
    public function bulkCardPdf(Request $request, string $userId, string $asramaUuid)
    {
        try {
            $dormitory = $this->enforceDormitoryScope($asramaUuid);
            $activeYear = AcademicYear::where('is_active', true)->first();

            $query = DormitoryPermit::with([
                'student',
                'student.currentClassHistory.studyGroup.gradeLevel',
                'room',
            ])
                ->where('dormitory_id', $asramaUuid)
                ->where('academic_year_id', $activeYear?->id);

            $permitIds = array_values(array_filter((array) $request->input('permit_ids', [])));

            if ($permitIds !== []) {
                $query->whereIn('id', $permitIds);
            } else {
                if ($request->filled('status')) {
                    $query->whereIn('status', $request->status === 'approved' ? ['approved', 'returned'] : [$request->status]);
                }

                if ($request->filled('permit_type')) {
                    $query->where('permit_type', $request->permit_type);
                }

                if ($request->filled('start_date') && $request->filled('end_date')) {
                    $query->whereBetween('departure_datetime', [$request->start_date, $request->end_date]);
                }
            }

            // Kartu boleh dicetak meski izin masih menunggu; hanya izin
            // ditolak yang tidak dicetak.
            $query->whereIn('status', ['pending', 'approved', 'picked_up', 'returned', 'overdue', 'late_return']);

            $permits = $query->orderBy('departure_datetime')->orderBy('created_at')->get();

            if ($permits->isEmpty()) {
                return redirect()->back()->with('warning', 'Tidak ada izin yang memenuhi filter untuk dicetak.');
            }

            $now = now();
            $qrs = [];
            $logoData = null;
            $logoPath = public_path('build/images/alim-dark-name.png');
            if (is_file($logoPath)) {
                $logoData = 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath));
            }

            foreach ($permits as $permit) {
                $permit->getOrCreateScanToken();
                $qrs[$permit->id] = LjkQrRenderer::pngDataUri(
                    json_encode($permit->qrPayload() ?? ['token' => $permit->scan_token]),
                    420, 5, 'Q',
                    QrBranding::logoPath(),
                    QrBranding::ratio()
                );
            }

            $html = view('dormitory.permits.bulk-card-pdf', compact('dormitory', 'permits', 'userId', 'now', 'qrs', 'logoData'))->render();

            $output = app(CardPdfRenderer::class)->renderA4($html);
            $filename = 'cetak-kartu-izin-'.now()->format('Ymd-His').'.pdf';

            return response($output, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Length' => strlen($output),
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating bulk permit cards PDF: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());

            return redirect()->back()->with('error', 'Gagal membuat PDF: '.$e->getMessage());
        }
    }

    /**
     * Aksi massal untuk izin terpilih: setujui, tolak, atau kembalikan ke menunggu.
     */
    public function bulkAction(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);

        $data = $request->validate([
            'action' => 'required|in:approve,reject,reset,delete,late_confirm',
            'permit_ids' => 'required|array|min:1',
            'permit_ids.*' => 'uuid',
            'note' => 'nullable|string|max:500',
        ], [
            'permit_ids.required' => 'Pilih minimal satu izin.',
            'permit_ids.*.uuid' => 'ID izin tidak valid.',
        ]);

        $action = $data['action'];

        if (in_array($action, ['approve', 'reject', 'reset'], true)) {
            $this->authorizePermitApprover($asramaUuid);
        } else {
            $this->authorizeCardManager($asramaUuid);
        }

        $note = filled($data['note'] ?? null) ? trim((string) $data['note']) : null;

        $permits = DormitoryPermit::with('student')
            ->where('dormitory_id', $asramaUuid)
            ->whereIn('id', $data['permit_ids'])
            ->get();

        $done = 0;
        $failed = [];

        if ($permits->isEmpty()) {
            $failed[] = 'Tidak ada izin yang ditemukan untuk aksi ini (mungkin halaman sudah basi)';
        }

        foreach ($permits as $permit) {
            $name = $permit->student?->name ?? $permit->id;

            try {
                if ($action === 'approve') {
                    if ($permit->status !== DormitoryPermit::STATUS_PENDING) {
                        $failed[] = "{$name} (status bukan menunggu)";

                        continue;
                    }
                    $this->leave->approve($permit->id, $asramaUuid, $note);
                    DormitoryAudit::log('DORMITORY_PERMIT_APPROVED', 'dormitory_permits', $permit->id);
                } elseif ($action === 'reject') {
                    if (! $permit->canTransitionTo(DormitoryPermit::STATUS_REJECTED)) {
                        $failed[] = "{$name} (tidak dapat ditolak dari status saat ini)";

                        continue;
                    }
                    $this->leave->reject($permit->id, $asramaUuid, $note);
                    DormitoryAudit::log('DORMITORY_PERMIT_REJECTED', 'dormitory_permits', $permit->id);
                } elseif ($action === 'reset') {
                    if (! in_array($permit->status, [DormitoryPermit::STATUS_APPROVED, DormitoryPermit::STATUS_REJECTED], true) || $permit->pickup_scanned_at) {
                        $failed[] = "{$name} (hanya izin belum keluar)";

                        continue;
                    }
                    $this->resetPermitToPending($permit, $note);
                    DormitoryAudit::log('DORMITORY_PERMIT_RESET_PENDING', 'dormitory_permits', $permit->id);
                } elseif ($action === 'late_confirm') {
                    if (! in_array($permit->status, [DormitoryPermit::STATUS_APPROVED, DormitoryPermit::STATUS_OVERDUE, DormitoryPermit::STATUS_PICKED_UP], true)) {
                        $failed[] = "{$name} (hanya izin aktif yang dapat dikonfirmasi terlambat)";

                        continue;
                    }
                    $this->markLateReturnConfirmed($permit, $note);
                    DormitoryAudit::log('DORMITORY_PERMIT_LATE_CONFIRMED', 'dormitory_permits', $permit->id, [
                        'reason' => $note,
                    ]);
                } else {
                    if (in_array($permit->status, [DormitoryPermit::STATUS_PICKED_UP, DormitoryPermit::STATUS_RETURNED, DormitoryPermit::STATUS_LATE_RETURN], true)) {
                        $failed[] = "{$name} (izin sudah berjalan)";

                        continue;
                    }
                    $permit->delete();
                    DormitoryAudit::log('DORMITORY_PERMIT_DELETED', 'dormitory_permits', $permit->id);
                }

                $done++;
            } catch (\Throwable $e) {
                Log::warning('Bulk permit action gagal: '.$e->getMessage(), ['permit_id' => $permit->id, 'action' => $action]);
                $failed[] = "{$name} (".$e->getMessage().')';
            }
        }

        $label = match ($action) {
            'approve' => 'disetujui',
            'reject' => 'ditolak',
            'reset' => 'dikembalikan ke menunggu',
            'late_confirm' => 'dikonfirmasi terlambat',
            default => 'dihapus',
        };

        $message = "{$done} izin berhasil {$label}.";
        if ($failed !== []) {
            $message .= ' '.count($failed).' izin dilewati: '.implode(', ', head($failed, 5)).(count($failed) > 5 ? ', dll.' : '').'.';
        }

        return back()->with($done > 0 ? 'success' : 'error', $message);
    }

    private function resetPermitToPending(DormitoryPermit $permit, ?string $note = null): void
    {
        $oldStatus = $permit->status;

        TransaksiKunci::jalankan(function () use ($permit, $oldStatus, $note) {
            $permit->forceFill([
                'status' => DormitoryPermit::STATUS_PENDING,
                'approved_by' => null,
                'approved_at' => null,
                'approval_note' => $note,
            ])->save();

            if ($oldStatus === DormitoryPermit::STATUS_APPROVED) {
                // Kembalikan status santri dari ON_LEAVE ke status asrama.
                $statusService = app(StudentStatusService::class);
                if ($statusService->currentStatus($permit->student_id) === StudentBoardingStatus::ON_LEAVE) {
                    $statusService->transition(
                        studentId: $permit->student_id,
                        toStatus: StudentBoardingStatus::IN_DORM,
                        contextSubjectType: 'DormitoryPermit',
                        contextSubjectId: $permit->id,
                        note: 'Status izin dikembalikan ke menunggu',
                    );
                }
            }
        });
    }

    /**
     * Tandai izin sebagai Terlambat Kembali (dikonfirmasi) — santri sudah
     * mengonfirmasi akan terlambat, sehingga tidak dikenai sanksi poin saat
     * kembali.
     */
    private function markLateReturnConfirmed(DormitoryPermit $permit, ?string $note = null): void
    {
        TransaksiKunci::jalankan(function () use ($permit, $note) {
            $details = $permit->pickup_details ?? [];
            $details['late_return_confirmed'] = true;
            $details['late_return_confirmed_at'] = now()->toDateTimeString();
            if ($note !== null && $note !== '') {
                $details['late_return_note'] = $note;
            }

            $permit->forceFill([
                'status' => DormitoryPermit::STATUS_LATE_RETURN,
                'pickup_details' => $details,
                'late_return_reason' => $note ?: $permit->late_return_reason,
                'late_return_confirmed_by' => auth()->id(),
                'late_return_confirmed_at' => now(),
            ])->save();
        });
    }

    // ── Scan & Verify ───────────────────────────────────────────

    /**
     * Scan page for internal use (requires auth).
     */
    public function scan(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = $this->enforceDormitoryScope($asramaUuid);

        $search = trim((string) $request->query('search', ''));
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $period = in_array($request->query('period'), ['today', 'week', 'month', 'all'], true)
            ? $request->query('period')
            : 'all';

        // Tanggal efektif untuk masing-masing sumber data (mengikuti period, kecuali user pilih date range eksplisit)
        [$fromDate, $toDate] = $this->resolveDateRange($period, $dateFrom, $dateTo);

        $baseQuery = function () use ($asramaUuid, $search) {
            $q = DormitoryPermit::with(['student', 'room', 'mahrom', 'approvedBy'])
                ->where('dormitory_id', $asramaUuid);

            if ($search !== '') {
                $q->where(function ($sq) use ($search) {
                    $sq->whereHas('student', fn ($st) => $st->where('name', 'like', "%{$search}%"));
                });
            }

            return $q;
        };

        // 1. Permit yang belum dipindai (menunggu penjemputan) — status approved/overdue
        // dan belum pernah di-scan. Overdue (lewat jadwal berangkat tapi belum keluar)
        // juga perlu bisa dicatat keluar.
        $awaitingScan = $baseQuery()
            ->whereIn('status', ['approved', 'overdue'])
            ->whereNull('pickup_scanned_at')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('departure_datetime', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('departure_datetime')
            ->get();

        // 1b. Izin massal yang masih menunggu — disetujui otomatis saat kartu di-scan
        // atau saat dicatat manual lewat tombol "Catat Keluar".
        $massalPending = $baseQuery()
            ->where('status', 'pending')
            ->whereNull('pickup_scanned_at')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('departure_datetime', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('departure_datetime')
            ->get()
            ->filter(fn ($p) => $p->isMassal())
            ->values();

        // 2. Sudah dijemput (sudah meninggalkan asrama, menunggu kepulangan) — status picked_up
        $sudahDijemput = $baseQuery()
            ->where('status', 'picked_up')
            ->whereNotNull('pickup_scanned_at')
            ->whereNull('return_scanned_at')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('pickup_scanned_at', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('pickup_scanned_at')
            ->get();

        // 2b. Izin terlambat kembali yang belum dicatat kembali (late_return) — sudah keluar, menunggu scan/catat kembali.
        $terlambatBelumKembali = $baseQuery()
            ->where('status', 'late_return')
            ->whereNull('return_scanned_at')
            ->orderByDesc('departure_datetime')
            ->get();

        // 3. Riwayat kepulangan (sudah kembali ke asrama) — status returned
        $riwayatKepulangan = $baseQuery()
            ->where('status', 'returned')
            ->whereNotNull('return_scanned_at')
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('actual_return_datetime', [$fromDate.' 00:00:00', $toDate.' 23:59:59']))
            ->orderByDesc('actual_return_datetime')
            ->limit(20)
            ->get();

        $activeFilterCount = ($search !== '' ? 1 : 0) + ($period !== 'all' ? 1 : 0) + ($dateFrom ? 1 : 0) + ($dateTo ? 1 : 0);

        return view('dormitory.permits.scan', compact(
            'dormitory', 'userId', 'awaitingScan', 'massalPending', 'sudahDijemput', 'terlambatBelumKembali', 'riwayatKepulangan',
            'search', 'dateFrom', 'dateTo', 'period', 'activeFilterCount'
        ));
    }

    /**
     * Process QR scan with state machine: first scan records pickup, second scan records return.
     */
    public function scanStore(Request $request, string $userId, string $asramaUuid)
    {
        if (! $request->user()) {
            return response()->json(['success' => false, 'message' => 'Anda harus terlebih dahulu masuk.'], 401);
        }

        try {
            // Accept either scan_url (URL lengkap dengan query parameter t/token) or token directly.
            // Data penjemput otomatis diambil dari pengajuan izin (companion_name/companion_relation).
            $request->validate([
                'scan_url' => ['nullable', 'string', 'max:2048'],
                'token' => ['nullable', 'string', 'min:10'],
                'note' => ['nullable', 'string', 'max:500'],
                'picker_name' => ['nullable', 'string', 'max:191'],
                'picker_relation' => ['nullable', 'string', 'max:100'],
                'picker_phone' => ['nullable', 'string', 'max:30'],
            ]);

            $rawInput = $request->filled('scan_url') ? $request->input('scan_url') : $request->input('token');
            $rawInput = trim((string) $rawInput);

            // Strip surrounding quotes ("..." or '...') if user accidentally copied them
            if (strlen($rawInput) >= 2 && (($rawInput[0] === '"' && substr($rawInput, -1) === '"') || ($rawInput[0] === "'" && substr($rawInput, -1) === "'"))) {
                $rawInput = substr($rawInput, 1, -1);
            }

            $token = $this->extractTokenFromUrl($rawInput) ?? $rawInput;
            $token = urldecode($token);
            $token = trim($token);

            if (empty($token)) {
                return $this->scanResponse($request, 'Format scan tidak benar — gunakan scan URL atau masukkan token.', false);
            }

            $audit = app(DormitoryQrAudit::class);

            if (! DormitoryPermit::verifyScanToken($token)) {
                \Log::debug('Token verifikasi gagal', ['token_input' => $token]);
                $audit->record($request, $asramaUuid, 'scan_izin', 'failed', reason: 'Token tidak valid, kedaluwarsa, atau sudah dicabut.');

                return $this->scanResponse($request, 'Token tidak valid, kedaluwarsa, atau izin tidak ditemukan.', false);
            }

            $permit = DormitoryPermit::where('dormitory_id', $asramaUuid)
                ->where('scan_token', $token)
                ->first();

            if (! $permit) {
                $audit->record($request, $asramaUuid, 'scan_izin', 'failed', reason: 'Token bukan milik asrama ini.');

                return $this->scanResponse($request, 'Token tidak cocok dengan izin di asrama ini.', false);
            }

            if ($permit->scan_token_revoked_at) {
                $audit->record($request, $asramaUuid, 'scan_izin', 'failed', $permit->id, reason: 'Token sudah dicabut.');

                return $this->scanResponse($request, 'QR izin ini sudah dicabut oleh pengasuh.', false);
            }

            if ($permit->isScanTokenExpired()) {
                $audit->record($request, $asramaUuid, 'scan_izin', 'failed', $permit->id, reason: 'Token kedaluwarsa.');

                return $this->scanResponse($request, 'QR izin ini sudah kedaluwarsa. Cetak ulang kartu dari halaman perizinan.', false);
            }

            if (in_array($permit->status, ['approved', 'overdue'], true) && $permit->needsPickupAuthorization()) {
                $audit->record($request, $asramaUuid, 'scan_keluar', 'blocked', $permit->id, reason: 'Penjemput belum diverifikasi.');

                return $this->scanResponse($request, 'Penjemput belum diverifikasi oleh Kepala/Wakil Asrama. Scan keluar diblokir sampai penjemput disetujui.', false);
            }

            if ($permit->isPickupRejected() && ! $permit->isMassal()) {
                $audit->record($request, $asramaUuid, 'scan_keluar', 'blocked', $permit->id, reason: 'Penjemput ditolak.');

                return $this->scanResponse($request, 'Penjemput ditolak oleh pengasuh. QR tidak dapat digunakan untuk keluar asrama.', false);
            }

            $user = $request->user();

            // Izin massal yang belum disetujui: scan pertama = setujui izin.
            // Status kembali ke response agar kartu dipindai ulang untuk keluar.
            if ($permit->status === 'pending' && $permit->isMassal() && is_null($permit->pickup_scanned_at)) {
                try {
                    $this->leave->approve($permit->id, $asramaUuid, 'Disetujui otomatis saat scan kartu.');
                    $audit->record($request, $asramaUuid, 'scan_izin', 'success', $permit->id, reason: 'Izin massal disetujui lewat scan.');

                    return $this->scanResponse(
                        $request,
                        'Izin '.($permit->student?->name ?? 'santri').' disetujui. Pindai ulang kartu untuk mencatat penjemputan.',
                        true,
                        ['student_name' => $permit->student?->name, 'status' => 'approved', 'need_picker' => true]
                    );
                } catch (\Throwable $e) {
                    return $this->scanResponse($request, 'Izin belum dapat disetujui: '.$e->getMessage(), false);
                }
            }

            // --- Fase 1: scan keluar — approved/overdue → picked_up -----------
            if (($permit->status === 'approved' || $permit->status === 'overdue') && is_null($permit->pickup_scanned_at) && $permit->canTransitionTo('picked_up')) {
                $pickerName = trim((string) $request->input('picker_name', ''));
                $pickerRelation = trim((string) $request->input('picker_relation', ''));
                $pickerPhone = trim((string) $request->input('picker_phone', ''));

                if ($pickerName === '') {
                    $pickerName = $permit->companion_name ?? '';
                }
                if ($pickerRelation === '') {
                    $pickerRelation = $permit->companion_relation ?? '';
                }

                // Izin massal: penjemput wajib diisi saat scan keluar.
                if ($permit->isMassal() && $pickerName === '') {
                    $audit->record($request, $asramaUuid, 'scan_keluar', 'failed', $permit->id, reason: 'Nama penjemput belum diisi.');

                    return $this->scanResponse(
                        $request,
                        'Izin massal: isi nama penjemput terlebih dahulu sebelum mencatat keluar asrama.',
                        false,
                        ['student_name' => $permit->student?->name, 'status' => 'need_picker']
                    );
                }

                $scanTime = now();
                if ($permit->isMassal()) {
                    if ($pickerName !== ($permit->companion_name ?? '')) {
                        $permit->companion_name = $pickerName;
                        $permit->companion_relation = $pickerRelation !== '' ? $pickerRelation : null;
                        if ($pickerPhone !== '') {
                            $permit->companion_phone = $pickerPhone;
                        }
                        $permit->companion_is_mahrom = false;
                        $permit->pickup_authorization_note = 'Penjemput diisi saat scan keluar oleh '.($user?->name ?? 'petugas').'.';
                        $permit->pickup_authorized_by = $user?->id;
                        $permit->pickup_authorized_at = $scanTime;
                    } elseif (! $permit->pickup_authorized_at) {
                        $permit->pickup_authorized_by = $user?->id;
                        $permit->pickup_authorized_at = $scanTime;
                    }
                    $permit->pickup_authorization_status = 'approved';
                }
                $permit->pickup_scanned_at = $scanTime;
                $permit->pickup_scanned_by = $user?->id;
                $permit->last_actioned_by = $user?->id;
                $permit->status = DormitoryPermit::STATUS_PICKED_UP;
                $permit->secondary_status = 'di_luar';
                $permit->scanned_at = $scanTime;
                $permit->last_actioned_by = $user?->id;
                $permit->pickup_details = array_merge($permit->pickup_details ?? [], [
                    'mode' => 'manual_scan',
                    'scanned_at' => $scanTime->toDateTimeString(),
                    'scanner_name' => $user?->name ?? 'Anonymous',
                    'picker_name' => $pickerName,
                    'picker_relation' => $pickerRelation,
                    'note' => $request->input('note', ''),
                ]);
                $permit->save();
                $audit->record($request, $asramaUuid, 'scan_keluar', 'success', $permit->id, reason: 'Scan keluar berhasil.');

                // Notifikasi WA wali santri: santri dijemput.
                try {
                    app(GuardianWhatsAppNotifier::class)->notifyPickedUp($permit);
                } catch (\Throwable $e) {
                    Log::warning('WA notif picked_up gagal: '.$e->getMessage());
                }

                $this->service->notifyPermitPickedUpInApp($permit);

                $studentName = $permit->student?->name ?? 'Santri';
                $pickerDisplay = $pickerName !== ''
                    ? "oleh {$pickerName}".($pickerRelation !== '' ? ' ('.ucfirst($pickerRelation).')' : '')
                    : 'berhasil dicatat';

                return $this->scanResponse(
                    $request,
                    "Keluar asrama {$studentName} {$pickerDisplay} berhasil dicatat. Status sekarang: Sedang di Luar Asrama.",
                    true,
                    ['student_name' => $studentName, 'status' => 'picked_up'],
                    redirect()->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
                );
            }

            // --- Fase 2: scan kembali — picked_up → returned ------------------
            if (in_array($permit->status, ['picked_up', 'late_return'], true) && is_null($permit->return_scanned_at) && $permit->canTransitionTo('returned')) {
                $scanTime = now();
                $permit->return_scanned_at = $scanTime;
                $permit->return_scanned_by = $user?->id;
                $permit->actual_return_datetime = $scanTime;
                $permit->last_actioned_by = $user?->id;
                $permit->status = DormitoryPermit::STATUS_RETURNED;
                $permit->secondary_status = 'kembali';
                $permit->return_details = array_merge($permit->return_details ?? [], [
                    'mode' => 'manual_scan',
                    'scanned_at' => $scanTime->toDateTimeString(),
                    'scanner_name' => $user?->name ?? 'Anonymous',
                    'note' => $request->input('note', ''),
                ]);
                $permit->save();
                $audit->record($request, $asramaUuid, 'scan_kembali', 'success', $permit->id, reason: 'Scan kembali berhasil.');

                // Notifikasi WA wali santri: santri kembali ke asrama.
                try {
                    app(GuardianWhatsAppNotifier::class)->notifyReturned($permit);
                } catch (\Throwable $e) {
                    Log::warning('WA notif returned gagal: '.$e->getMessage());
                }

                $this->service->notifyPermitReturnedInApp($permit);

                $studentName = $permit->student?->name ?? 'Santri';

                return $this->scanResponse(
                    $request,
                    "Kepulangan {$studentName} berhasil dicatat. Status sekarang: Sudah Kembali.",
                    true,
                    ['student_name' => $studentName, 'status' => 'returned'],
                    redirect()->route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
                );
            }

            // Kartu KADALUARSA: santri sudah kembali → QR tidak berlaku lagi.
            if ($permit->status === 'returned' || ! is_null($permit->return_scanned_at)) {
                $nama = $permit->student?->name ?? 'Santri';
                $waktu = $permit->actual_return_datetime?->format('d/m/Y H:i') ?? '-';

                return $this->scanResponse(
                    $request,
                    "KARTU KADALUARSA — {$nama} sudah kembali ke asrama pada {$waktu}. QR Code kartu perizinan ini tidak berlaku lagi.",
                    false,
                    ['student_name' => $nama, 'status' => 'expired', 'returned_at' => $waktu],
                    null
                );
            }

            // Status lain tidak memungkinkan pemindaian
            return $this->scanResponse($request, 'Izin ini tidak dapat dipindai pada kondisi saat ini.', false);

        } catch (\Throwable $e) {
            \Log::error('ScanStore error', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return $this->scanResponse($request, 'Terjadi kesalahan internal: '.$e->getMessage(), false);
        }
    }

    /**
     * Handle pickup (berangkat) via modal action.
     */
    public function pickup(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'picker_name' => ['nullable', 'string', 'max:191'],
            'picker_relation' => ['nullable', 'string', 'max:100'],
            'picker_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = $request->user();

        $permit = DormitoryPermit::with('student')
            ->where('dormitory_id', $asramaUuid)
            ->where('id', $permitUuid)
            ->first();

        if (! $permit) {
            return response()->json([
                'success' => false,
                'message' => 'Izin tidak ditemukan.',
            ], 404);
        }

        if ($permit->needsPickupAuthorization() || $permit->isPickupRejected()) {
            return response()->json([
                'success' => false,
                'message' => $permit->isPickupRejected()
                    ? 'Penjemput ditolak oleh pengasuh.'
                    : 'Penjemput belum diverifikasi oleh Kepala/Wakil Asrama.',
            ], 422);
        }

        // Izin massal yang masih menunggu: disetujui dulu (seperti scan pertama),
        // lalu langsung dicatat keluar dalam satu aksi manual. Nama penjemput
        // wajib diisi sebelum izin disetujui agar tidak ada izin disetujui tanpa
        // data penjemput.
        if ($permit->status === 'pending' && $permit->isMassal() && is_null($permit->pickup_scanned_at)) {
            $pickerNamePending = trim((string) $request->input('picker_name', ''));
            if ($pickerNamePending === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Izin massal: isi nama penjemput terlebih dahulu.',
                ], 422);
            }

            try {
                $this->leave->approve($permit->id, $asramaUuid, 'Disetujui saat catat keluar manual.');
                DormitoryAudit::log('DORMITORY_PERMIT_APPROVED', 'dormitory_permits', $permit->id);
                $permit = $permit->fresh(['student']);
            } catch (\Throwable $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Izin belum dapat disetujui: '.$e->getMessage(),
                ], 422);
            }
        }

        // Hanya bisa pickup jika status approved/overdue dan belum pernah dipickup.
        // Setelah pickup, status menjadi 'picked_up' dan menunggu kepulangan via returnRecord.
        if (($permit->status === 'approved' || $permit->status === 'overdue') && is_null($permit->pickup_scanned_at)) {
            $scanNow = now();
            $scanTime = $scanNow->toDateTimeString();
            $scannerName = $user?->name ?? 'Anonymous';
            $pickerName = trim((string) $request->input('picker_name', ''));
            $pickerRelation = trim((string) $request->input('picker_relation', ''));
            $pickerPhone = trim((string) $request->input('picker_phone', ''));

            if ($pickerName === '') {
                $pickerName = $permit->companion_name ?? '';
            }
            if ($pickerRelation === '') {
                $pickerRelation = $permit->companion_relation ?? '';
            }

            if ($permit->isMassal() && $pickerName === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Izin massal: isi nama penjemput terlebih dahulu.',
                ], 422);
            }

            if ($permit->isMassal()) {
                if ($pickerName !== ($permit->companion_name ?? '')) {
                    // Petugas mengganti/mengisi penjemput saat penjemputan.
                    $permit->companion_name = $pickerName;
                    $permit->companion_relation = $pickerRelation !== '' ? $pickerRelation : null;
                    if ($pickerPhone !== '') {
                        $permit->companion_phone = $pickerPhone;
                    }
                    $permit->companion_is_mahrom = false;
                    $permit->pickup_authorization_note = 'Penjemput diisi saat penjemputan oleh '.$scannerName.'.';
                    $permit->pickup_authorized_by = $user?->id;
                    $permit->pickup_authorized_at = $scanNow;
                } elseif (! $permit->pickup_authorized_at) {
                    $permit->pickup_authorized_by = $user?->id;
                    $permit->pickup_authorized_at = $scanNow;
                }
                $permit->pickup_authorization_status = 'approved';
            }

            $permit->pickup_scanned_at = $scanNow;
            $permit->pickup_scanned_by = $user?->id;
            $permit->last_actioned_by = $user?->id;
            $permit->status = 'picked_up';
            $permit->scanned_at = $scanNow;
            $permit->pickup_details = array_merge($permit->pickup_details ?? [], [
                'mode' => 'manual_pickup',
                'scanned_at' => $scanTime,
                'scanner_name' => $scannerName,
                'picker_name' => $pickerName,
                'picker_relation' => $pickerRelation,
                'note' => $request->input('note') ?? '',
            ]);
            $permit->save();

            try {
                app(GuardianWhatsAppNotifier::class)
                    ->notifyPickedUp($permit->fresh(['student']));
            } catch (\Throwable $e) {
                Log::warning('WA notif pickup manual gagal: '.$e->getMessage());
            }

            $this->service->notifyPermitPickedUpInApp($permit->fresh(['student']));

            $pickerDisplay = $pickerName !== ''
                ? "oleh {$pickerName}".($pickerRelation !== '' ? ' ('.ucfirst($pickerRelation).')' : '')
                : 'berhasil dicatat';

            return response()->json([
                'success' => true,
                'message' => "Keluar asrama {$permit->student->name} {$pickerDisplay} berhasil dicatat. Status sekarang: Sedang di Luar Asrama.",
                'status' => 'picked_up',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Izin ini tidak dapat diambil pada kondisi saat ini.',
        ], 422);
    }

    /**
     * Update permit status manually via UI.
     */
    public function updateStatus(Request $request, string $userId, string $asramaUuid, string $permitUuid)
    {
        $request->validate([
            'status' => ['required', 'in:approved,overdue,picked_up,returned,rejected,late_return'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        $permit = DormitoryPermit::with('student')
            ->where('dormitory_id', $asramaUuid)
            ->where('id', $permitUuid)
            ->first();

        if (! $permit) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Izin tidak ditemukan.',
                ], 404);
            }

            return back()->with('error', 'Izin tidak ditemukan.');
        }

        $oldStatus = $permit->status;
        $newStatus = $request->input('status');

        // Validasi transisi status memakai SATU sumber kebenaran (model).
        if (! $permit->canTransitionTo($newStatus)) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => "Transisi status '$oldStatus' -> '$newStatus' tidak diperbolehkan.",
                ], 422);
            }

            return back()->with('error', "Transisi status '$oldStatus' -> '$newStatus' tidak diperbolehkan.");
        }

        $permit->status = $newStatus;
        $permit->last_actioned_by = $user?->id;

        // Update field spesifik sesuai status
        if ($newStatus === 'picked_up' && ($permit->needsPickupAuthorization() || $permit->isPickupRejected())) {
            $message = $permit->isPickupRejected()
                ? 'Penjemput ditolak oleh pengasuh.'
                : 'Penjemput belum diverifikasi oleh Kepala/Wakil Asrama.';

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        if ($newStatus === 'returned' && is_null($permit->pickup_scanned_at)) {
            $permit->pickup_scanned_at = now();
            $permit->scanned_at = now();
        }
        if ($newStatus === 'returned') {
            $permit->actual_return_datetime = now();
            $permit->return_scanned_at = now();
        }

        if ($newStatus === 'late_return') {
            $permit->pickup_details = array_merge($permit->pickup_details ?? [], [
                'late_return_confirmed' => true,
                'late_return_confirmed_at' => now()->toDateTimeString(),
                'late_return_note' => $request->input('note'),
            ]);
            $permit->late_return_reason = $request->input('note') ?: $permit->late_return_reason;
            $permit->late_return_confirmed_by = $user?->id;
            $permit->late_return_confirmed_at = now();
        }

        $permit->save();

        try {
            $notifier = app(GuardianWhatsAppNotifier::class);
            if ($newStatus === 'picked_up') {
                $notifier->notifyPickedUp($permit->fresh(['student']));
            } elseif ($newStatus === 'returned') {
                $notifier->notifyReturned($permit->fresh(['student']));
            } elseif ($newStatus === 'approved') {
                $notifier->notifyPermitApproved($permit->fresh(['student']));
            } elseif ($newStatus === 'rejected') {
                $notifier->notifyPermitRejected($permit->fresh(['student']), $request->input('note'));
            }
        } catch (\Throwable $e) {
            Log::warning('WA notif update status izin gagal: '.$e->getMessage());
        }

        if ($newStatus === 'picked_up') {
            $this->service->notifyPermitPickedUpInApp($permit->fresh(['student']));
        } elseif ($newStatus === 'returned') {
            $this->service->notifyPermitReturnedInApp($permit->fresh(['student']));
        }

        $message = "Status izin {$permit->student->name} diubah menjadi '{$permit->status_text}'.";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Resolve date range based on period or manual dates.
     *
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
     * Extract scan token from a full URL.
     *
     * Accepts formats like:
     * - https://alim.id/permits/verify?t=<token>
     * - https://alim.id/permits/verify?token=<token>
     * - https://api.example.com/anything/<token>
     */
    private function extractTokenFromUrl(string $scanUrl): ?string
    {
        $scanUrl = trim($scanUrl);

        // QR kartu izin berisi payload JSON (token + metadata).
        // Ambil token di dalamnya agar kamera dan input manual sama-sama bekerja.
        if (str_starts_with($scanUrl, '{')) {
            $payload = json_decode($scanUrl, true);
            if (is_array($payload) && ! empty($payload['token'])) {
                return (string) $payload['token'];
            }
        }

        // Already a raw token (no scheme, no slashes) — return as-is
        if (! preg_match('/^[a-z]+:\/\//i', $scanUrl) && ! str_contains($scanUrl, '/')) {
            return $scanUrl;
        }

        // Try parse_url for query parameter extraction
        $parts = parse_url($scanUrl);
        if ($parts === false) {
            return null;
        }

        // Extract from query first (?t=... or ?token=...)
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            foreach (['t', 'token', 'permit_token', 'scan_token'] as $key) {
                if (! empty($query[$key])) {
                    return $query[$key];
                }
            }
        }

        // Fallback: last path segment if URL is like /verify/<token>
        if (! empty($parts['path'])) {
            $segments = array_values(array_filter(explode('/', $parts['path'])));
            if (! empty($segments)) {
                $last = end($segments);
                // Skip path segments that look like routes (no dots, no '=')
                if (strlen($last) >= 10 && ! str_contains($last, '=')) {
                    return $last;
                }
            }
        }

        return null;
    }

    /**
     * Return JSON for AJAX scans, redirect for HTML form fallback.
     */
    private function scanResponse(Request $request, string $message, bool $success, array $data = [], ?RedirectResponse $redirect = null)
    {
        if ($request->wantsJson() || $request->ajax()) {
            $payload = array_merge([
                'success' => $success,
                'message' => $message,
            ], $data);

            return response()->json($payload, $success ? 200 : 422);
        }

        if ($success) {
            return $redirect
                ? $redirect->with('success', $message)
                : back()->with('success', $message);
        }

        return back()->withErrors(['token' => $message])->withInput();
    }

    /**
     * Public verify page - accepts token as query param or form input.
     */
    public function verify(Request $request)
    {
        $token = $request->query('t');

        // Jika ada token query, verifikasi otomatis
        if ($token) {
            if (DormitoryPermit::verifyScanToken($token)) {
                $permit = DormitoryPermit::where('scan_token', $token)->first();

                if ($permit) {
                    // Halaman publik hanya untuk informasi — pemindaian hanya boleh dilakukan oleh staf asrama.
                    return view('dormitory.permits.verify', [
                        'permit' => $permit,
                        'success' => 'Tunjukkan halaman ini kepada staf asrama untuk dipindai.',
                    ]);
                }
            }

            // Token invalid atau izin tidak ditemukan
            return view('dormitory.permits.verify', [
                'error' => 'Token tidak valid atau izin tidak ditemukan.',
                'token' => $token,
            ]);
        }

        return view('dormitory.permits.verify', compact('token'));
    }

    /**
     * Handle verify action from both internal scan page and public verify page.
     */
    public function verifyStore(Request $request)
    {
        $request->validate([
            'token' => 'required|string|min:10',
            'action' => 'sometimes|in:pickup:return,return',
        ]);

        if (! DormitoryPermit::verifyScanToken($request->token)) {
            return back()->withErrors(['token' => 'Token tidak valid atau izin tidak ditemukan.'])->withInput();
        }

        $permit = DormitoryPermit::where('scan_token', trim((string) $request->token))->first();

        if (! $permit) {
            return back()->withErrors(['token' => 'Token tidak cocok dengan izin mana pun.'])->withInput();
        }

        if ($request->action === 'return') {
            try {
                $this->leave->recordReturn(
                    permitId: $permit->id,
                    dormitoryId: $permit->dormitory_id,
                    actualReturnDatetime: $request->actual_return_datetime ?? now(),
                );

                return redirect()->route('user.asrama.permits.verify', ['userId' => $request->route('userId'), 't' => $request->token])
                    ->with('success', 'Santri berhasil ditandai sudah kembali.');
            } catch (\Exception $e) {
                return back()->withErrors(['return' => $e->getMessage()])->withInput();
            }
        }

        // Default: pickup mode (status approved/overdue, belum pernah dipindai)
        if (($permit->status === 'approved' || $permit->status === 'overdue') && is_null($permit->pickup_scanned_at)) {
            $scanTime = now();
            $scannerName = auth()->user()?->name ?? 'Anonymous';
            $permit->update([
                'pickup_scanned_at' => $scanTime,
                'pickup_scanned_by' => auth()->id(),
                'scanned_at' => $scanTime,
                'last_actioned_by' => auth()->id(),
                'status' => 'picked_up',
                'pickup_details' => [
                    'mode' => 'web',
                    'scanned_at' => $scanTime->toDateTimeString(),
                    'scanner_name' => $scannerName,
                ],
            ]);

            return redirect()->route('user.asrama.permits.verify', ['userId' => $request->route('userId'), 't' => $request->token])
                ->with('success', 'Keluar asrama berhasil dicatat. Status sekarang: Sedang di Luar Asrama.');
        }

        return back()->withErrors(['token' => 'Izin ini tidak dapat dipindai pada kondisi saat ini.'])->withInput();
    }

    /**
     * Public verify by token — direct URL open from mobile/camera scan.
     * Handles both first scan (pickup) and second scan (return) automatically based on current status.
     */
    public function publicVerify(string $userId, string $token)
    {
        if (! DormitoryPermit::verifyScanToken($token)) {
            return view('dormitory.permits.verify', [
                'token' => null,
                'error' => 'Token tidak valid. Izin tidak ditemukan.',
            ]);
        }

        $permit = DormitoryPermit::where('scan_token', $token)->first();

        if (! $permit) {
            return view('dormitory.permits.verify', [
                'token' => null,
                'error' => 'Token tidak cocok dengan data izin.',
            ]);
        }

        // Halaman publik hanya untuk informasi — pemindaian hanya boleh dilakukan oleh staf asrama.
        return view('dormitory.permits.verify', compact('permit'), [
            'success' => 'Tunjukkan halaman ini kepada staf asrama untuk dipindai.',
        ]);
    }

    /**
     * Global list — system-wide permits for the dashboard "Lihat Semua" link.
     */
    public function allPermits(Request $request)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = DormitoryPermit::with(['student', 'room', 'dormitory', 'approvedBy', 'mahrom'])
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id));

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->whereHas('student', fn ($st) => $st->where('name', 'like', "%{$q}%"))
                ->orWhereHas('dormitory', fn ($dm) => $dm->where('name', 'like', "%{$q}%"))
                ->orWhere('purpose', 'like', "%{$q}%")
            );
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('created_at', [
                Carbon::parse($request->start_date)->startOfDay(),
                Carbon::parse($request->end_date)->endOfDay(),
            ]);
        }

        $permits = $query->orderByDesc('created_at')->paginate(20)->withQueryString();

        $baseQuery = fn () => DormitoryPermit::when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id));

        return view('system.permits.index', [
            'permits' => $permits,
            'activeYear' => $activeYear,
            'dormitories' => Dormitory::select('id', 'name')->orderBy('name')->get(),
            'stats' => [
                'total' => $baseQuery()->count(),
                'pending' => $baseQuery()->where('status', 'pending')->count(),
                'approved' => $baseQuery()->where('status', 'approved')->count(),
                'picked_up' => $baseQuery()->where('status', 'picked_up')->count(),
                'overdue' => $baseQuery()->where('status', 'overdue')->count(),
                'rejected' => $baseQuery()->where('status', 'rejected')->count(),
                'returned' => $baseQuery()->where('status', 'returned')->count(),
            ],
        ]);
    }
}
