<?php

namespace App\Services\Boarding;

use App\Domain\Events\BoardingPermitDecided;
use App\Domain\Events\BoardingPermitSubmitted;
use App\Domain\Exceptions\ActivePermitExistsException;
use App\Domain\Exceptions\QuotaExceededException;
use App\Domain\Services\BoardingRulesEngine;
use App\Domain\Services\BoardingTimelineService;
use App\Domain\Types\DefaultBoardingContext;
use App\Events\Boarding\LeaveApproved;
use App\Events\Boarding\LeaveReturned;
use App\Models\BoardingPolicy;
use App\Models\Dormitory;
use App\Models\DormitoryLeavePolicy;
use App\Models\DormitoryPermit;
use App\Models\DormitoryStaffAssignment;
use App\Models\GtkProfile;
use App\Models\PermitType;
use App\Models\Student;
use App\Models\StudentMahrom;
use App\Models\User;
use App\Services\DormitoryService;
use App\Services\Notifications\GuardianWhatsAppNotifier;
use App\Services\Notifications\WhatsAppGatewayService;
use App\Services\NotificationUniversalService;
use App\Support\TransaksiKunci;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Full leave-request lifecycle:
 *
 *   submit()              → Rules Engine → create permit
 *   approve()             → Rules Engine → change status ON_LEAVE
 *   reject()              → update status PERMIT_REJECTED, keep IN_DORM
 *   recordReturn()        → update status IN_DORM, mark quota consumed
 *
 * Every state change goes through StudentStatusService (single source of truth)
 * and emits a timeline event (full audit trail).
 */
class LeaveWorkflowService
{
    /**
     * Kategori izin khusus — diperoleh dari PermitType::where('category', 'special')
     * — selalu butuh approval kepala_asrama / admin_asrama dan tidak di-auto-approve
     * walaupun policy.auto_approve_gtk = true.
     */
    public static function getSpecialPermitTypes(): array
    {
        // Izin khusus dan darurat selalu memerlukan approval kepala/wakil.
        return PermitType::whereIn('category', ['special', 'emergency'])->pluck('code')->toArray();
    }

    public function __construct(
        private readonly BoardingRulesEngine $engine,
        private readonly BoardingTimelineService $timeline,
        private readonly StudentStatusService $status,
    ) {}

    /**
     * Check whether a user is GTK yang ditugaskan di asrama ini
     * (Pembagian Tugas / scope staf asrama aktif). GTK di luar asrama
     * tidak dianggap GTK asrama.
     */
    private function isGtkAsrama(?string $userId, string $dormitoryId): bool
    {
        if (! $userId) {
            return false;
        }

        $isAssigned = DormitoryStaffAssignment::query()
            ->active()
            ->forUser($userId)
            ->forDormitory($dormitoryId)
            ->exists();

        if (! $isAssigned) {
            return false;
        }

        // GTK asrama = punya profil GTK atau memakai peran berbau GTK.
        // Asrama di sini diwakili penugasan aktif pada asrama tersebut.
        return $this->isGtk($userId);
    }

    /**
     * Check whether a user is GTK asrama (fallback umum: GTK profile / role gtk).
     */
    private function isGtk(?string $userId): bool
    {
        if (! $userId) {
            return false;
        }
        $user = User::find($userId);
        $roleNames = $user ? $user->getRoleNames()->map(fn ($n) => strtolower($n)) : collect();
        // GTK typically has a role containing 'gtk' or the user has a GTK profile
        $hasGtkProfile = GtkProfile::where('user_id', $userId)->exists();
        if ($hasGtkProfile) {
            return true;
        }
        // Fallback: check Spatie roles for any GTK-ish role
        foreach ($roleNames as $r) {
            if (strpos($r, 'gtk') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a user is kepala_asrama or admin_asrama.
     */
    private function isApprover(?string $userId): bool
    {
        if (! $userId) {
            return false;
        }
        try {
            $user = User::find($userId);
            if (! $user) {
                return false;
            }
            $roleNames = $user->getRoleNames();
            foreach ($roleNames as $r) {
                if (in_array(strtolower(trim((string) $r)), ['kepala_asrama', 'admin_asrama'])) {
                    return true;
                }
            }
        } catch (\Throwable $e) { /* Spatie may not be configured */
        }

        return false;
    }

    // ── Submit ──────────────────────────────────────────────────

    /**
     * Validate & submit a new leave request.
     *
     * Handles:
     *   - Emergency auto-detect: permit_type === 'darurat' or is_emergency flag
     *   - GTK auto-approve when policy permits
     *   - Emergency WA notification to kepala_asrama
     *
     * @param  array<string, mixed>  $data  Validated from StorePermitRequest
     */
    public function submit(array $data, string $dormitoryId, string $activeYearId): DormitoryPermit
    {
        $student = Student::find($data['student_id']);
        $permitType = (string) ($data['permit_type'] ?? '');

        // ── Persetujuan orang tua/wali wajib dicatat untuk semua jenis izin ──
        $guardianConfirmed = (bool) ($data['guardian_consent_confirmed'] ?? false);
        if (! $guardianConfirmed) {
            throw new \InvalidArgumentException('Persetujuan orang tua/wali wajib dicatat sebelum izin diajukan.');
        }

        $data['guardian_approval_status'] = 'approved';
        $data['guardian_approved_at'] = now();
        $data['guardian_approval_channel'] = $data['guardian_approval_channel'] ?? 'manual';
        $data['guardian_approval_note'] = $data['guardian_approval_note'] ?? null;
        unset($data['guardian_consent_confirmed']);

        // ── Sinkronisasi master jenis izin & policy per-asrama ──────
        // Jenis izin yang dinonaktifkan di master atau di asrama tidak boleh
        // tetap bisa diajukan lewat request manual.
        $permitTypeMaster = PermitType::where('code', $permitType)->first();
        if ($permitTypeMaster && ! $permitTypeMaster->is_active) {
            throw new \InvalidArgumentException('Jenis izin ini sedang dinonaktifkan oleh pengelola pondok.');
        }

        // Izin melebihi batas hari (default 3) tetap boleh diajukan, tetapi
        // tidak di-auto-approve: wajib disetujui Kepala/Wakil Asrama.
        $maxDays = (int) config('asrama.max_learning_leave_days', 3);
        $isLongLeave = false;
        if (! empty($data['departure_datetime']) && ! empty($data['expected_return_datetime'])) {
            $departureCheck = CarbonImmutable::parse($data['departure_datetime']);
            $returnCheck = CarbonImmutable::parse($data['expected_return_datetime']);
            $isLongLeave = $returnCheck->greaterThan($departureCheck->addDays($maxDays));
        }

        $leavePolicy = DormitoryLeavePolicy::where('dormitory_id', $dormitoryId)
            ->where('permit_type', $permitType)
            ->first();

        if ($leavePolicy && ! $leavePolicy->is_enabled) {
            throw new \InvalidArgumentException('Jenis izin ini dinonaktifkan untuk asrama ini.');
        }

        // 1. Pre-submit policy evaluation (run through Rules Engine for context,
        //    but never block submission here — the controller layer may choose to).
        $policy = $this->resolvePolicy($student, $dormitoryId);
        $departure = CarbonImmutable::parse($data['departure_datetime']);
        $dorm = Dormitory::find($dormitoryId);
        $context = new DefaultBoardingContext(
            $student,
            $dorm,
            $policy,
            'leave_request',
            $departure,
            ['permit_type' => $data['permit_type']],
            [],
            false
        );

        // Run evaluation for context (logging later) and get decision for blocking check
        $decision = $this->engine->evaluate($context);

        // ── Hard guard: tolak kalau ada izin aktif (pending / approved / picked_up / overdue)
        $this->assertNoActivePermit($data['student_id'], $activeYearId);

        // ── Quota check (separate dari Rules Engine agar mode "shared_with_pulang" & "own_quota" bisa dievaluasi konsisten)
        $isSpecialFlag = ! empty($data['is_special_permission']);
        $isEmergencyEarly = (bool) ($data['is_emergency'] ?? false) || ($data['permit_type'] ?? '') === 'darurat';
        try {
            $this->assertQuotaAvailable(
                $student, $dormitoryId, (string) $data['permit_type'],
                $departure, $isEmergencyEarly, $isSpecialFlag
            );
        } catch (QuotaExceededException $e) {
            // ⚠️ FIX: Kuota harus selalu ditolak kecuali special permission aktif atau aturan lain yang sah
            // JANGAN biarkan exception diabaikan hanya karena canBeBypassed() = true
            // Hanya jika special permission active yang dikirim di data, maka lewati
            if (! $isSpecialFlag) {
                // Re-throw exception — kuota habis dan tidak ada special permission → tolak pengajuan
                throw $e;
            }
            // Jika special permission active, lewati quota check (izinkan proceed)
        }

        // Block if quota exhausted and cannot be bypassed. Aturan yang
        // meminta override juga harus ditolak, kecuali special permission.
        if (($decision->isDenied() && ! $decision->canBeBypassed())
            || ($decision->requiresOverride() && ! $isSpecialFlag)) {
            $denyReason = $decision->firstDenyReason()
                ?: 'Pengajuan tidak dapat diproses karena melebihi kuota.';
            throw new QuotaExceededException(
                $denyReason,
                [
                    'policy_code' => $decision->toArray()['rule_results'][0]['policy_code'] ?? null,
                    'strategy' => $decision->toArray()['rule_results'][0]['metadata']['strategy'] ?? null,
                ]
            );
        }

        // ── Permit creation is NOT blocked by rules — we record the outcome even on denial. ──

        $mobile = ($data['guardian_approval_channel'] ?? null) === 'wali_mobile';
        // Mahrom resolution (UI already fills some fields, but we validate here)
        if (! empty($data['mahrom_id'])) {
            $mahrom = StudentMahrom::where('id', $data['mahrom_id'])
                ->where('student_id', $data['student_id'])
                ->where('is_active', true)
                ->first();
            if ($mahrom) {
                $data['companion_name'] = $mahrom->name;
                $data['companion_relation'] = $mahrom->relationship_text;
                $data['companion_phone'] = $mahrom->phone ?: ($mobile ? ($data['companion_phone'] ?? null) : $mahrom->phone);
            }
        }
        $data['companion_is_mahrom'] = $mobile
            ? ! empty($data['mahrom_id'])
            : isset($data['companion_is_mahrom']);

        // ── Safeguarding penjemput ──────────────────────────────────
        // Penjemput dari mahrom/orang tua langsung terverifikasi. Keluarga
        // di luar daftar mahrom tetap boleh diajukan, tetapi scan keluar
        // diblokir sampai Kepala/Wakil Asrama menyetujui.
        $pickupAuthorization = $this->resolvePickupAuthorization($data, $student);
        if (! empty($data['is_massal'])) {
            // Izin massal: penjemput belum ditentukan. Tidak perlu verifikasi
            // penjemput; data penjemput diisi saat scan keluar.
            $pickupAuthorization = ['status' => 'approved', 'note' => 'Izin massal: penjemput diisi saat scan keluar.'];
            // Tandai massal sejak awal agar seluruh alur (termasuk notifikasi)
            // mengenali status massal; izin massal tidak mengirim pemberitahuan.
            $data['pickup_details'] = array_merge($data['pickup_details'] ?? [], ['massal' => true]);
        }
        unset($data['is_massal']);
        $data['pickup_authorization_status'] = $pickupAuthorization['status'];
        $data['pickup_authorization_note'] = $pickupAuthorization['note'];
        $data['pickup_authorized_by'] = null;
        $data['pickup_authorized_at'] = null;

        $data['dormitory_id'] = $dormitoryId;
        $data['academic_year_id'] = $activeYearId;
        $data['id'] = $data['id'] ?? (string) Str::uuid();

        // Resolve creator: prefer explicit, then current auth user, else fail fast.
        $creator = $data['created_by'] ?? auth()->user()?->id;
        if (! $creator) {
            throw new \RuntimeException(
                'LeaveWorkflowService::submit requires an authenticated user to be logged in. '.
                'Ensure the request goes through an authenticated session or pass "created_by" explicitly.'
            );
        }
        $data['created_by'] = $creator;

        // ── Emergency detection ──────────────────────────────────────
        $isEmergency = (bool) ($data['is_emergency'] ?? false)
                      || ($data['permit_type'] ?? '') === 'darurat';

        $data['is_emergency'] = $isEmergency;

        // Emergency permits set status to pending_for_approval (not auto-pending)
        // Only kepala_asrama/admin_asrama can approve these
        // WA notification will fire after commit

        // ── Auto-approve sesuai pengaturan asrama ──────────────────
        // Izin biasa (kategori default, mis. pulang terjadwal) adalah hak
        // santri dan tidak perlu approval. Izin khusus menunggu Kepala/Wakil
        // Asrama, kecuali petugas GTK asrama (yang ditugaskan di asrama ini)
        // saat Auto-approve GTK Asrama aktif. Izin darurat & izin panjang
        // (melebihi batas hari) selalu menunggu Kepala/Wakil Asrama.
        $permitCategory = $permitTypeMaster?->category;
        $isOrdinaryPermit = $permitCategory === 'default';
        $isEmergencyPermit = $permitCategory === 'emergency' || $permitType === 'darurat';
        $requiresApproval = $leavePolicy?->requires_approval ?? true;

        // Izin panjang (melebihi batas hari) selalu butuh approval Kepala Asrama.
        $shouldAutoApprove = $isOrdinaryPermit && ! $isLongLeave;
        if (! $isOrdinaryPermit && ! $isLongLeave && ! $isEmergencyPermit) {
            if (! $requiresApproval) {
                $shouldAutoApprove = true;
            } elseif (! empty($data['is_special_permission'])) {
                $shouldAutoApprove = true;
            } elseif ($this->isGtkAsrama($creator, $dormitoryId) && $leavePolicy?->auto_approve_gtk) {
                $shouldAutoApprove = true;
            } elseif ($leavePolicy?->auto_approve_kepala_asrama
                && ($creatorUser = User::find($creator))
                && app(DormitoryPolicyAccess::class)->canManageQuota($creatorUser, $dormitoryId)) {
                $shouldAutoApprove = true;
            }
        }

        // Selalu buat sebagai pending dahulu. Auto-approve harus melewati
        // approve() agar status santri, timeline, dan notifikasi tetap sinkron.
        $data['status'] = 'pending';

        $permit = TransaksiKunci::jalankan(function () use ($data) {
            return DormitoryPermit::create($data);
        });

        DB::afterCommit(function () use ($permit, $isEmergency, $pickupAuthorization) {
            Event::dispatch(new BoardingPermitSubmitted($permit));

            // ── Emergency WA notification to kepala_asrama ──────────────
            if ($isEmergency) {
                $this->notifyKepalaAsramaOfEmergency($permit);
            }

            // ── Notifikasi penjemput di luar mahrom ─────────────────────
            if (($pickupAuthorization['status'] ?? null) === 'pending') {
                try {
                    app(NotificationUniversalService::class)->notifyDormitoryStaff(
                        $permit->dormitory_id,
                        [
                            'module' => 'dormitory',
                            'reference_type' => 'dormitory_permit',
                            'reference_id' => $permit->id,
                            'type' => 'warning',
                            'action' => 'pickup_authorization_pending',
                            'title' => 'Penjemput perlu diverifikasi: '.($permit->student?->name ?? '-'),
                            'message' => 'Penjemput '.($permit->companion_name ?? '-').' di luar daftar mahrom. Setujui/tolak sebelum scan keluar.',
                            'action_url' => route('user.asrama.permits.show', [
                                'userId' => auth()->id(),
                                'asramaUuid' => $permit->dormitory_id,
                                'permitUuid' => $permit->id,
                            ]),
                            'action_text' => 'Verifikasi Penjemput',
                            'priority' => 'high',
                        ]
                    );
                } catch (\Throwable $e) {
                    \Log::warning('Notif penjemput pending gagal: '.$e->getMessage());
                }
            }
        });

        if ($shouldAutoApprove && ! $mobile) {
            try {
                $permit = $this->approve(
                    $permit->id,
                    $dormitoryId,
                    'Disetujui otomatis sesuai pengaturan asrama.'
                );
            } catch (QuotaExceededException $e) {
                // Permit tetap pending agar pengasuh dapat meninjau kuota.
                \Log::warning('Auto-approve izin ditahan karena kuota: '.$e->getMessage(), [
                    'permit_id' => $permit->id,
                    'student_id' => $permit->student_id,
                ]);
            }
        }

        // Pengajuan yang masih menunggu persetujuan: kabari wali & kepala
        // asrama. Pengajuan yang auto-approved sudah dikabari lewat event
        // persetujuan agar tidak dobel. Izin massal: pengajuan tidak dikabari WA,
        // tetapi notifikasi saat dijemput/kembali tetap berjalan.
        if ($permit->status !== DormitoryPermit::STATUS_APPROVED && ! $permit->isMassal()) {
            try {
                app(GuardianWhatsAppNotifier::class)->notifyPermitSubmitted($permit->fresh(['student']));
            } catch (\Throwable $e) {
                \Log::warning('WA notif pengajuan izin gagal: '.$e->getMessage());
            }
        }

        return $permit;
    }

    // ── Guards (validasi pengajuan izin) ─────────────────────────

    /**
     * Tolak pengajuan baru kalau siswa masih punya izin yang belum selesai.
     * Status yang dianggap aktif: pending, approved, picked_up, overdue.
     */
    public function assertNoActivePermit(string $studentId, string $activeYearId): void
    {
        $active = DormitoryPermit::where('student_id', $studentId)
            ->where('academic_year_id', $activeYearId)
            ->whereIn('status', ['pending', 'approved', 'picked_up', 'overdue', 'late_return'])
            ->orderByDesc('departure_datetime')
            ->first();

        if ($active) {
            $label = $active->permit_type_text ?? $active->permit_type;
            throw new ActivePermitExistsException(
                "Santri masih memiliki izin {$label} yang belum selesai. ".
                'Selesaikan izin sebelumnya sebelum mengajukan izin baru.',
                [
                    'existing_permit_id' => $active->id,
                    'status' => $active->status,
                    'permit_type' => $active->permit_type,
                    'departure_datetime' => optional($active->departure_datetime)->toIso8601String(),
                ]
            );
        }
    }

    /**
     * Cek kuota izin berdasarkan policy. Skip kalau emergency/special permission
     * (sesuai flag emergency_bypass_quota di policy).
     *
     * @throws QuotaExceededException
     */
    public function assertQuotaAvailable(
        ?Student $student,
        string $dormitoryId,
        string $permitType,
        CarbonImmutable $departure,
        bool $isEmergency,
        bool $isSpecial
    ): void {
        $policy = DormitoryLeavePolicy::where('dormitory_id', $dormitoryId)
            ->where('permit_type', $permitType)
            ->first();

        if (! $policy) {
            return;
        }

        // ── Emergency & Special permission bypass (sesuai policy)
        if ($isEmergency && $policy->emergency_bypass_quota) {
            return;
        }
        if ($isSpecial) {
            return;
        }

        // ── Izin khusus: pakai special_quota_mode
        if (in_array($permitType, self::getSpecialPermitTypes(), true)) {
            $mode = $policy->special_quota_mode ?? 'none';
            if ($mode === 'none') {
                return;
            }
            if ($mode === 'shared_with_pulang') {
                $pulangPolicy = DormitoryLeavePolicy::where('dormitory_id', $dormitoryId)
                    ->where('permit_type', 'pulang')->first();
                $this->checkPulangQuota(
                    $student?->id, $dormitoryId, $pulangPolicy, $departure, true
                );

                return;
            }
            // own_quota → pakai field existing
            $this->checkPeriodQuota($student?->id, $dormitoryId, $permitType, $policy, $departure);

            return;
        }

        // ── Izin pulang: pakai pulang_quota + pulang_quota_period (fallback ke quota_per_month)
        if ($permitType === 'pulang') {
            $this->checkPulangQuota(
                $student?->id, $dormitoryId, $policy, $departure, false
            );

            return;
        }

        // ── Darurat: default bypass
        if ($permitType === 'darurat') {
            return;
        }

        // ── Jenis izin lain (default/custom): tetap hormati kuota umum
        // yang diatur pada policy asrama. Sebelumnya jenis izin di luar
        // pulang/khusus tidak pernah dicek sama sekali.
        $this->checkPeriodQuota($student?->id, $dormitoryId, $permitType, $policy, $departure);
    }

    /**
     * Cek kuota berdasarkan kebijakan pulang (pulang quota).
     *
     * Alur validasi sesuai spesifikasi:
     *   1. Dapatkan konfigurasi kuota dari policy (via resolvePulangQuota)
     *   2. Hitung jumlah izin sah yang dimiliki santri di periode yang sama
     *      - Hanya hitung izin dengan status: approved, picked_up, returned, overdue
     *      - Tidak menghitung yang ditolak atau batal (pending/rejected)
     *   3. Bandingkan jumlah dengan kuota, lempok exception jika melebihi
     *
     * @param  bool  $includeSpecialTypes  true jika dipanggil dari mode shared_with_pulang
     */
    private function checkPulangQuota(
        ?string $studentId,
        string $dormitoryId,
        ?DormitoryLeavePolicy $policy,
        CarbonImmutable $departure,
        bool $includeSpecialTypes
    ): void {
        // Pastikan data dasar tersedia
        if (! $studentId || ! $policy) {
            \Log::debug('[CHECK_PULANG_QUOTA_EARLY_EXIT]', [
                'studentId' => $studentId,
                'hasPolicy' => (bool) $policy,
                'reason' => 'studentId kosong atau policy null',
            ]);

            return;
        }

        // Langkah 1: Ambil konfigurasi kuota dari policy
        $resolved = $policy->resolvePulangQuota();
        if (! $resolved) {
            \Log::debug('[CHECK_PULANG_QUOTA_NO_RESOLVED]', [
                'studentId' => $studentId,
                'dormitoryId' => $dormitoryId,
                'reason' => 'resolvePulangQuota() return null',
            ]);

            return;
        }

        $quota = (int) $resolved['quota'];
        $period = $resolved['period'];

        // Tentukan jenis izin yang dihitung
        $countTypes = $includeSpecialTypes
            ? array_merge(['pulang'], self::getSpecialPermitTypes())
            : ['pulang'];

        // Langkah 2: Hitung rentang periode sesuai pengaturan
        [$rangeStart, $rangeEnd] = $this->resolvePeriodRange($departure, $period);

        // Hitung jumlah izin sah (yang sudah masuk siklus dan belum dibatalkan)
        $used = DormitoryPermit::where('student_id', $studentId)
            ->where('dormitory_id', $dormitoryId)
            ->whereIn('permit_type', $countTypes)
            ->whereIn('status', ['approved', 'picked_up', 'returned', 'overdue', 'late_return'])
            ->where('departure_datetime', '>=', $rangeStart)
            ->where('departure_datetime', '<', $rangeEnd)
            ->count();

        // DEBUG: log full state before threshold check
        \Log::debug('[CHECK_PULANG_QUOTA_DEBUG]', [
            'studentId' => $studentId,
            'dormitoryId' => $dormitoryId,
            'period' => $period,
            'rangeStart' => $rangeStart->toDateTimeString(),
            'rangeEnd' => $rangeEnd->toDateTimeString(),
            'used' => $used,
            'quota' => $quota,
            'countTypes' => $countTypes,
            'includeSpecialTypes' => $includeSpecialTypes,
            'willThrow' => ($used >= $quota),
        ]);

        // Langkah 3: Bandingkan dengan kuota
        if ($used >= $quota) {
            // Debug log untuk diagnosa lebih lanjut
            \Log::debug('[QUOTA_EXCEEDED_DEBUG]', [
                'student_id' => $studentId,
                'dormitory_id' => $dormitoryId,
                'permit_type' => $includeSpecialTypes ? 'pulang+special' : 'pulang',
                'used' => $used,
                'quota' => $quota,
                'period' => $period,
                'range_start' => $rangeStart->toDateTimeString(),
                'range_end' => $rangeEnd->toDateTimeString(),
            ]);

            throw new QuotaExceededException(
                "Santri telah mencapai kuota izin pulang ({$used}/{$quota}) untuk periode {$period}. ".
                'Ajukan special permission jika bersifat mendesak.',
                [
                    'period' => $period,
                    'used' => $used,
                    'quota' => $quota,
                    'mode' => $includeSpecialTypes ? 'shared_with_pulang' : 'pulang',
                ]
            );
        }
    }

    /**
     * Cek kuota izin khusus yang punya kuota sendiri (mode own_quota).
     *
     * Alur validasi sesuai spesifikasi:
     *   1. Cari konfigurasi kuota pada policy (pake field quota_* yang paling spesifik yang diisi)
     *   2. Hitung jumlah izin sah milik santri di periode yang sama
     *   3. Bandingkan dengan kuota, lempok exception jika melebihi
     */
    private function checkPeriodQuota(
        ?string $studentId,
        string $dormitoryId,
        string $permitType,
        DormitoryLeavePolicy $policy,
        CarbonImmutable $departure
    ): void {
        if (! $studentId) {
            return;
        }

        // Langkah 1: Resolver kuota terpusat (minggu > bulan > semester > tahun)
        $resolved = $policy->resolveGeneralQuota();

        // Tidak ada kuota / kuota 0 → tidak ada batasan
        if (! $resolved) {
            return;
        }

        $quota = $resolved['quota'];
        $period = $resolved['period'];

        // Langkah 2: Hitung rentang periode
        [$rangeStart, $rangeEnd] = $this->resolvePeriodRange($departure, $period);

        // Hitung jumlah izin sah (status sudah melewati tahap aktif dan belum dibatalkan)
        $used = DormitoryPermit::where('student_id', $studentId)
            ->where('dormitory_id', $dormitoryId)
            ->where('permit_type', $permitType)
            ->whereIn('status', ['approved', 'picked_up', 'returned', 'overdue', 'late_return'])
            ->where('departure_datetime', '>=', $rangeStart)
            ->where('departure_datetime', '<', $rangeEnd)
            ->count();

        // Langkah 3: Bandingkan dengan kuota
        if ($used >= $quota) {
            \Log::debug('[QUOTA_EXCEEDED_DEBUG]', [
                'student_id' => $studentId,
                'dormitory_id' => $dormitoryId,
                'permit_type' => $permitType,
                'used' => $used,
                'quota' => $quota,
                'period' => $period,
                'range_start' => $rangeStart->toDateTimeString(),
                'range_end' => $rangeEnd->toDateTimeString(),
            ]);

            throw new QuotaExceededException(
                "Santri telah mencapai kuota izin {$permitType} ({$used}/{$quota}) untuk periode {$period}.",
                [
                    'permit_type' => $permitType,
                    'period' => $period,
                    'used' => $used,
                    'quota' => $quota,
                    'mode' => 'own_quota',
                ]
            );
        }
    }

    /**
     * Inspect kuota untuk permit tertentu tanpa throw exception. Return array berisi:
     *   - used   : jumlah izin yang sudah terpakai
     *   - quota  : batas kuota (null = tanpa batas)
     *   - over   : true jika used >= quota
     *   - period : label periode (monthly/semester/etc) atau null
     *
     * @return array{used: int, quota: int|null, over: bool, period: string|null}
     */
    public function inspectQuotaForPermit(
        string $studentId,
        string $dormitoryId,
        string $permitType,
        CarbonImmutable $departure,
        bool $isSpecial = false
    ): array {
        if (! $studentId) {
            return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
        }

        $policy = DormitoryLeavePolicy::where('dormitory_id', $dormitoryId)
            ->where('permit_type', $permitType)
            ->first();

        // Izin khusus: mode none → tanpa batas
        if ($isSpecial) {
            $mode = $policy?->special_quota_mode ?? 'none';
            if ($mode === 'none') {
                return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
            }
            if ($mode === 'own_quota' && $policy) {
                return $this->inspectOwnQuota($studentId, $permitType, $policy, $departure);
            }
            // shared_with_pulang → pakai policy pulang
            $pulangPolicy = DormitoryLeavePolicy::where('dormitory_id', $dormitoryId)
                ->where('permit_type', 'pulang')
                ->first();
            if (! $pulangPolicy) {
                return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
            }

            return $this->inspectPulangWithSpecial($studentId, $pulangPolicy, $departure);
        }

        // Izin pulang biasa
        if ($permitType === 'pulang' && $policy) {
            return $this->inspectPulangQuota($studentId, $policy, $departure);
        }

        // Jenis izin default/custom: cek kuota umum bila diatur.
        if ($policy) {
            return $this->inspectOwnQuota($studentId, $permitType, $policy, $departure);
        }

        return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
    }

    private function inspectOwnQuota(string $studentId, string $permitType, DormitoryLeavePolicy $policy, CarbonImmutable $departure): array
    {
        // Langkah 1: Resolver kuota terpusat
        $resolved = $policy->resolveGeneralQuota();

        if (! $resolved) {
            return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
        }

        $quota = $resolved['quota'];
        $period = $resolved['period'];

        // Langkah 2: Hitung rentang periode
        [$rangeStart, $rangeEnd] = $this->resolvePeriodRange($departure, $period);

        // Hitung jumlah izin sah
        $used = DormitoryPermit::where('student_id', $studentId)
            ->where('dormitory_id', $policy->dormitory_id)
            ->where('permit_type', $permitType)
            ->whereIn('status', ['approved', 'picked_up', 'returned', 'overdue', 'late_return'])
            ->where('departure_datetime', '>=', $rangeStart)
            ->where('departure_datetime', '<', $rangeEnd)
            ->count();

        return [
            'used' => (int) $used,
            'quota' => $quota,
            'over' => $used >= $quota,
            'period' => $period,
        ];
    }

    private function inspectPulangQuota(string $studentId, DormitoryLeavePolicy $policy, CarbonImmutable $departure): array
    {
        $resolved = $policy->resolvePulangQuota();
        if (! $resolved) {
            return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
        }

        [$rangeStart, $rangeEnd] = $this->resolvePeriodRange($departure, $resolved['period']);

        $used = DormitoryPermit::where('student_id', $studentId)
            ->where('dormitory_id', $policy->dormitory_id)
            ->where('permit_type', 'pulang')
            ->whereIn('status', ['approved', 'picked_up', 'returned', 'overdue', 'late_return'])
            ->where('departure_datetime', '>=', $rangeStart)
            ->where('departure_datetime', '<', $rangeEnd)
            ->count();

        return [
            'used' => (int) $used,
            'quota' => (int) $resolved['quota'],
            'over' => $used >= (int) $resolved['quota'],
            'period' => $resolved['period'],
        ];
    }

    private function inspectPulangWithSpecial(string $studentId, DormitoryLeavePolicy $pulangPolicy, CarbonImmutable $departure): array
    {
        $resolved = $pulangPolicy->resolvePulangQuota();
        if (! $resolved) {
            return ['used' => 0, 'quota' => null, 'over' => false, 'period' => null];
        }

        [$rangeStart, $rangeEnd] = $this->resolvePeriodRange($departure, $resolved['period']);

        $used = DormitoryPermit::where('student_id', $studentId)
            ->where('dormitory_id', $pulangPolicy->dormitory_id)
            ->whereIn('permit_type', array_merge(['pulang'], self::getSpecialPermitTypes()))
            ->whereIn('status', ['approved', 'picked_up', 'returned', 'overdue', 'late_return'])
            ->where('departure_datetime', '>=', $rangeStart)
            ->where('departure_datetime', '<', $rangeEnd)
            ->count();

        return [
            'used' => (int) $used,
            'quota' => (int) $resolved['quota'],
            'over' => $used >= (int) $resolved['quota'],
            'period' => $resolved['period'],
        ];
    }

    /**
     * Resolve window [start, end) untuk periode kalender tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolvePeriodRange(CarbonImmutable $departure, string $period): array
    {
        return match ($period) {
            'weekly', 'week' => [$departure->startOfWeek(), $departure->startOfWeek()->addWeek()],
            'monthly', 'month' => [$departure->firstOfMonth(), $departure->firstOfMonth()->addMonth()],
            'quarterly' => [
                $departure->copy()->startOfQuarter(),
                $departure->copy()->startOfQuarter()->addQuarter(),
            ],
            'semester' => $this->resolveSemesterRange($departure),
            'yearly', 'year' => [$departure->copy()->startOfYear(), $departure->copy()->startOfYear()->addYear()],
            default => [$departure->firstOfMonth(), $departure->firstOfMonth()->addMonth()],
        };
    }

    /**
     * Semester 1: Jul–Dec, Semester 2: Jan–Jun (umum Indonesia).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveSemesterRange(CarbonImmutable $departure): array
    {
        if ($departure->month >= 7) {
            return [
                $departure->copy()->setMonth(7)->startOfMonth(),
                $departure->copy()->addYear()->setMonth(1)->startOfMonth(),
            ];
        }

        return [
            $departure->copy()->setMonth(1)->startOfMonth(),
            $departure->copy()->setMonth(7)->startOfMonth(),
        ];
    }

    // ── Approve ─────────────────────────────────────────────────

    /**
     * Approve a permit → student moves to ON_LEAVE status.
     *
     * This calls the Rules Engine a second time to double-check approval is
     * consistent with current policy (quota may have changed since submission).
     */
    public function approve(string $permitId, string $dormitoryId, ?string $note = null): DormitoryPermit
    {
        $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->findOrFail($permitId);

        // Recheck kuota tepat sebelum approval. Pending permit tidak dihitung
        // sebagai pemakaian, jadi approval tetap bisa melewati batas jika
        // kuota terisi oleh pengajuan lain setelah permit ini dibuat.
        if ($permit->status === 'pending') {
            $this->assertQuotaAvailable(
                $permit->student,
                $dormitoryId,
                (string) $permit->permit_type,
                CarbonImmutable::instance($permit->departure_datetime ?? now()),
                (bool) $permit->is_emergency,
                (bool) $permit->is_special_permission,
            );
        }

        return TransaksiKunci::jalankan(function () use ($permit, $dormitoryId, $note) {
            // 1. Post-approval policy re-evaluation
            $student = $permit->student;
            $policy = $this->resolvePolicy($student, $dormitoryId);
            $context = new DefaultBoardingContext(
                $student,
                $student->dormitory ?? Dormitory::find($dormitoryId),
                $policy,
                'leave_approval',
                CarbonImmutable::now(),
                ['permit_type' => $permit->permit_type],
                [],
                false
            );
            $decision = $this->engine->evaluate($context);

            // 2. Update permit
            $permit->update([
                'status' => 'approved',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'approval_note' => $note,
            ]);

            // 3. Transition student status to ON_LEAVE
            $expectedReturn = $permit->expected_return_datetime
                ? CarbonImmutable::instance($permit->expected_return_datetime)
                : null;

            $this->status->markOnLeave(
                studentId: $permit->student_id,
                permitId: $permit->id,
                expectedReturnAt: $expectedReturn,
            );

            // 4. Dispatch domain event (deferred to after commit so it never
            //    fires inside a rollback path).
            DB::afterCommit(function () use ($permit, $note) {
                Event::dispatch(new BoardingPermitDecided(
                    permit: $permit,
                    decision: BoardingPermitDecided::APPROVED,
                    decidedBy: auth()->id(),
                    note: $note,
                ));
            });

            // 5. Dispatch integration event after commit so listeners that
            //    write attendance rows / push notifications never run inside
            //    a transaction that could roll back.
            if ($student = $permit->student) {
                DB::afterCommit(function () use ($permit, $student, $note) {
                    Event::dispatch(new LeaveApproved(
                        permit: $permit,
                        student: $student,
                        approvalNote: $note,
                    ));
                });
            }

            return $permit;
        });

        // Notifikasi izin disetujui dikirim oleh listener BoardingPermitDecided
        // agar tidak dobel dengan jalur event.

        return $permit;
    }

    // ── Reject ──────────────────────────────────────────────────

    /**
     * Reject a permit → student stays IN_DORM (or whatever current status is).
     */
    public function reject(string $permitId, string $dormitoryId, ?string $note = null): DormitoryPermit
    {
        $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->findOrFail($permitId);

        return TransaksiKunci::jalankan(function () use ($permit, $note) {
            // Update permit
            $permit->update([
                'status' => 'rejected',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
                'approval_note' => $note,
            ]);

            // Dispatch after commit to avoid noise if something else in
            // the same transaction later rolls back.
            DB::afterCommit(function () use ($permit, $note) {
                Event::dispatch(new BoardingPermitDecided(
                    permit: $permit,
                    decision: BoardingPermitDecided::REJECTED,
                    decidedBy: auth()->id(),
                    note: $note,
                ));
            });

            return $permit;
        });

        $this->notifyPermitGuardian($permit->fresh(['student']), 'rejected', $note);

        return $permit;
    }

    // ── Return ──────────────────────────────────────────────────

    /**
     * Record student return from leave → status back to IN_DORM.
     */
    public function recordReturn(string $permitId, string $dormitoryId, string $actualReturnDatetime): DormitoryPermit
    {
        $permit = DormitoryPermit::where('dormitory_id', $dormitoryId)->findOrFail($permitId);
        $student = $permit->student;

        return TransaksiKunci::jalankan(function () use ($permit, $student, $actualReturnDatetime) {
            $permit->update([
                'actual_return_datetime' => $actualReturnDatetime,
                'status' => 'returned',
            ]);

            // Transition status back to IN_DORM
            $this->status->markReturned(
                studentId: $permit->student_id,
                permitId: $permit->id,
            );

            // Dispatch integration event after commit so listeners that
            // touch attendance / notifications never run inside a rollback path.
            if ($student) {
                DB::afterCommit(function () use ($permit, $student) {
                    Event::dispatch(new LeaveReturned(
                        permit: $permit,
                        student: $student,
                        note: 'Student returned from leave.',
                    ));
                });
            }

            return $permit;
        });

        $this->notifyPermitGuardian($permit->fresh(['student']), 'returned');
        app(DormitoryService::class)->notifyPermitReturnedInApp($permit->fresh(['student']));

        return $permit;
    }

    /**
     * Notifikasi WA wali untuk penolakan dan kepulangan izin.
     * Khusus approval ditangani listener BoardingPermitDecided agar tidak dobel.
     */
    private function notifyPermitGuardian(DormitoryPermit $permit, string $stage, ?string $note = null): void
    {
        try {
            $notifier = app(GuardianWhatsAppNotifier::class);

            match ($stage) {
                'rejected' => $notifier->notifyPermitRejected($permit, $note),
                'returned' => $notifier->notifyReturned($permit),
                default => null,
            };
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('WA notif izin gagal: '.$e->getMessage());
        }
    }

    // ── Helpers ─────────────────────────────────────────────────

    private function resolvePolicy(?Student $student, string $dormitoryId): ?BoardingPolicy
    {
        return BoardingPolicy::query()
            ->select('boarding_policies.*')
            ->join('dormitory_policy_assignments', 'dormitory_policy_assignments.boarding_policy_id', '=', 'boarding_policies.id')
            ->where('dormitory_policy_assignments.target_id', $dormitoryId)
            ->where('dormitory_policy_assignments.policy_assignment_type', 'dormitory')
            ->where('boarding_policies.is_active', true)
            ->orderByDesc('dormitory_policy_assignments.priority')
            ->orderByDesc('dormitory_policy_assignments.effective_from')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status:string,note:string}
     */
    private function resolvePickupAuthorization(array $data, ?Student $student): array
    {
        $companionName = trim((string) ($data['companion_name'] ?? ''));
        $companionPhone = trim((string) ($data['companion_phone'] ?? ''));
        $mahromId = $data['mahrom_id'] ?? null;

        if (! $student) {
            return ['status' => 'pending', 'note' => 'Data santri tidak ditemukan; penjemput perlu diverifikasi.'];
        }

        $mahroms = StudentMahrom::where('student_id', $student->id)
            ->where('is_active', true)
            ->get();

        $matched = null;

        if ($mahromId) {
            $matched = $mahroms->firstWhere('id', $mahromId);
        }

        if (! $matched && $companionName !== '' && ($data['guardian_approval_channel'] ?? null) !== 'wali_mobile') {
            $matched = $mahroms->first(function (StudentMahrom $mahrom) use ($companionName, $companionPhone) {
                $sameName = mb_strtolower(trim((string) $mahrom->name)) === mb_strtolower($companionName);
                $samePhone = $companionPhone !== ''
                    && preg_replace('/\D+/', '', (string) $mahrom->phone) === preg_replace('/\D+/', '', $companionPhone);

                return $sameName || ($samePhone && $companionPhone !== '');
            });
        }

        if ($matched) {
            return [
                'status' => 'approved',
                'note' => 'Penjemput terdaftar sebagai mahrom/orang tua: '.$matched->name.' ('.$matched->relationship_text.').',
            ];
        }

        return [
            'status' => 'pending',
            'note' => 'Penjemput di luar daftar mahrom. Wajib diverifikasi Kepala/Wakil Asrama sebelum scan keluar.',
        ];
    }

    /**
     * Send WhatsApp notification to kepala_asrama / admin_asrama about emergency permit.
     */
    private function notifyKepalaAsramaOfEmergency(DormitoryPermit $permit): void
    {
        try {
            $policy = DormitoryLeavePolicy::where('dormitory_id', $permit->dormitory_id)
                ->where('permit_type', 'darurat')
                ->first();

            if ($policy && ! $policy->emergency_notify_wa_kepala) {
                return;
            }

            $roles = $policy?->emergency_approver_roles ?: ['kepala_asrama', 'admin_asrama'];

            // Find all users with configured approver roles.
            $targets = \DB::table('users')
                ->join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
                ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
                ->whereIn('roles.name', $roles)
                ->select('users.name', 'users.phone', 'users.no_hp')
                ->get();

            if ($targets->isEmpty()) {
                return;
            }

            $studentName = $permit->student?->name ?? '—';
            $dormitoryName = $permit->dormitory?->name ?? '—';
            $departureTime = $permit->departure_datetime ? $permit->departure_datetime->format('d/m/Y H:i') : '—';
            $dest = $permit->destination ?? '—';
            $emergName = $permit->emergency_contact_name ?? '—';
            $emergPhone = $permit->emergency_contact_phone ?? '—';

            $msg = "🚨 *PERINGATAN DARURAT — Izin Santri*\n\n"
                 .'Santri: '.$studentName."\n"
                 .'Asrama: '.$dormitoryName."\n"
                 .'Waktu Berangkat: '.$departureTime."\n"
                 .'Tujuan: '.$dest."\n"
                 .'Kontak Darurat: '.$emergName.' ('.$emergPhone.")\n\n"
                 .'Mohon segera periksa dan setujui izin ini.';

            foreach ($targets as $target) {
                $phone = preg_replace('/^0/', '62', (string) ($target->no_hp ?: $target->phone));
                if (! $phone || strlen($phone) < 10) {
                    continue;
                }
                $phone = preg_replace('/[^0-9]/', '', $phone);
                $sent = app(WhatsAppGatewayService::class)
                    ->send($phone, $msg, ['event' => 'emergency_leave', 'reference_type' => 'dormitory_permit', 'reference_id' => $permit->id]);
                \Log::channel('daily')->info('[EMERGENCY WA] '.($sent ? 'Terkirim' : 'Gagal').' ke '.$phone.': '.$msg);
            }
        } catch (\Throwable $e) {
            \Log::channel('daily')->error('[EMERGENCY WA] Notification failed: '.$e->getMessage());
        }
    }
}
