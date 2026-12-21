<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Domain\Exceptions\ActivePermitExistsException;
use App\Domain\Exceptions\QuotaExceededException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\CreateDormitoryPermitRequest;
use App\Models\DormitoryDataConsent;
use App\Models\DormitoryPermit;
use App\Models\DormitoryResident;
use App\Models\Student;
use App\Models\StudentHealthPermit;
use App\Models\StudentMahrom;
use App\Models\WaliSantri;
use App\Services\Boarding\LeaveWorkflowService;
use App\Support\AsramaConfig;
use App\Support\TransaksiKunci;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DormitoryPermitController extends Controller
{
    // ── POST /api/mobile/v1/dormitory-permit ───────────────────────────────

    public function store(CreateDormitoryPermitRequest $request, LeaveWorkflowService $workflow): JsonResponse
    {
        try {
            return TransaksiKunci::jalankan(fn () => $this->submitForStudent($request, $workflow));
        } catch (ActivePermitExistsException $e) {
            throw ValidationException::withMessages(['permit_type' => 'Masih ada izin aktif. Periksa riwayat izin terlebih dahulu.']);
        } catch (QuotaExceededException|\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['permit_type' => $e->getMessage()]);
        }
    }

    private function submitForStudent(CreateDormitoryPermitRequest $request, LeaveWorkflowService $workflow): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        // Verify wali links to this student (tenant-scoped)
        $link = WaliSantri::where('user_id', $user->id)
            ->where('student_id', $data['student_id'])
            ->operational()
            ->lockForUpdate()
            ->first();

        if (! $link || ! Student::whereKey($data['student_id'])
            ->where('school_id', $link->school_id)->where('status', 'active')
            ->whereNull('exit_date')->lockForUpdate()->first()) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'STUDENT_NOT_FOUND',
                    'message' => 'Santri tidak ditemukan atau Anda tidak memiliki akses.',
                ],
            ], 404);
        }

        // Tenant scope: validate student belongs to school context
        $schoolId = $request->attributes->get('schoolContextId');
        if ($schoolId) {
            $student = Student::where('id', $data['student_id'])
                ->where('school_id', $schoolId)
                ->first();
            if (! $student) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'STUDENT_NOT_FOUND',
                        'message' => 'Santri tidak ditemukan.',
                    ],
                ], 404);
            }
        }

        // Look up current dormitory/room assignment for the student
        $resident = DormitoryResident::where('student_id', $data['student_id'])
            ->where('is_active', true)
            ->orderByDesc('check_in_date')
            ->lockForUpdate()
            ->first();

        if (! $resident || ! $resident->academic_year_id || ! $resident->dormitory_id) {
            throw ValidationException::withMessages(['permit_type' => 'Santri belum memiliki penempatan asrama aktif.']);
        }
        if (AsramaConfig::consentRequiredForDormitory($resident->dormitory_id)
            && ! DormitoryDataConsent::activeFor($data['student_id'], $resident->dormitory_id)) {
            throw ValidationException::withMessages(['permit_type' => 'Persetujuan data wali belum dicatat. Hubungi asrama.']);
        }
        if ($data['permit_type'] === 'sakit' && ! StudentHealthPermit::where('student_id', $data['student_id'])
            ->where('dormitory_id', $resident->dormitory_id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $data['departure_datetime'])
            ->whereDate('end_date', '>=', $data['departure_datetime'])->exists()) {
            throw ValidationException::withMessages(['permit_type' => 'Izin sakit memerlukan keterangan UKS yang sudah disetujui.']);
        }

        // Verify referenced mahrom belongs to this student AND is active
        if (! empty($data['mahrom_id'])) {
            $mahrom = StudentMahrom::where('id', $data['mahrom_id'])
                ->where('student_id', $data['student_id'])
                ->lockForUpdate()
                ->first();

            if (! $mahrom) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'MAHROM_NOT_FOUND',
                        'message' => 'Mahrom tidak ditemukan untuk santri ini.',
                    ],
                ], 404);
            }

            if (! $mahrom->is_active) {
                return response()->json([
                    'success' => false,
                    'error' => [
                        'code' => 'MAHROM_INACTIVE',
                        'message' => 'Mahrom nonaktif tidak dapat digunakan untuk penjemputan.',
                    ],
                ], 422);
            }
        }

        if (empty($data['mahrom_id'])) {
            $request->validate([
                'companion_name' => 'required|string|max:100',
                'companion_relation' => 'required|string|max:50',
                'companion_phone' => 'required|string|min:10|max:20',
            ]);
        }

        $data['room_id'] = $resident->room_id;
        $data['created_by'] = $user->id;
        $data['guardian_consent_confirmed'] = true;
        $data['guardian_approval_channel'] = 'wali_mobile';
        $permit = $workflow->submit($data, $resident->dormitory_id, $resident->academic_year_id);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan surat izin berhasil dikirim dan menunggu persetujuan.',
            'data' => $this->formatPermit($permit),
        ], 201);
    }

    // ── GET /api/mobile/v1/dormitory-permits ───────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate(['student_id' => 'sometimes|required|uuid']);
        $studentIds = WaliSantri::where('user_id', $user->id)
            ->operational()
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->input('student_id')))
            ->pluck('student_id');

        if ($studentIds->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => ['permits' => [], 'total' => 0],
            ]);
        }

        $schoolId = $request->attributes->get('schoolContextId');
        $query = DormitoryPermit::with(['student:id,name,nisn'])
            ->whereIn('student_id', $studentIds);

        if ($schoolId) {
            $query->whereHas('student', fn ($q) => $q->where('school_id', $schoolId));
        }

        $permits = $query->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn ($p) => $this->formatPermit($p, true));

        return response()->json([
            'success' => true,
            'data' => [
                'permits' => $permits,
                'total' => $permits->count(),
            ],
        ]);
    }

    private function formatPermit(DormitoryPermit $p, bool $withStudent = false): array
    {
        $payload = [
            'id' => $p->id,
            'student_id' => $p->student_id,
            'permit_type' => $p->permit_type,
            'permit_type_text' => $p->permit_type_text,
            'destination' => $p->destination,
            'purpose' => $p->purpose,
            'departure_datetime' => $p->departure_datetime?->toIso8601String(),
            'expected_return_datetime' => $p->expected_return_datetime?->toIso8601String(),
            'actual_return_datetime' => $p->actual_return_datetime?->toIso8601String(),
            'status' => $p->status,
            'status_text' => $p->status_text,
            'is_overdue' => $p->is_overdue,
            'companion_name' => $p->companion_name,
            'companion_relation' => $p->companion_relation,
            'companion_phone' => $p->companion_phone,
            'pickup_authorization_status' => $p->pickup_authorization_status,
            'approval_note' => $p->approval_note,
            'created_at' => $p->created_at?->toIso8601String(),
            // QR kartu izin: hanya untuk izin aktif yang tokennya tidak dicabut petugas.
            'scan_token' => $this->activeScanToken($p),
            'scan_token_expires_at' => $p->scan_token_expires_at?->toIso8601String(),
        ];

        if ($withStudent && $p->student) {
            $payload['student'] = [
                'id' => $p->student->id,
                'name' => $p->student->name,
                'nisn' => $p->student->nisn,
            ];
        }

        return $payload;
    }

    private function activeScanToken(DormitoryPermit $p): ?string
    {
        $active = [DormitoryPermit::STATUS_APPROVED, DormitoryPermit::STATUS_OVERDUE, DormitoryPermit::STATUS_PICKED_UP];

        if (! in_array($p->status, $active, true) || $p->scan_token_revoked_at
            || $p->isScanTokenExpired() || (! $p->scan_token_expires_at && $p->defaultScanTokenExpiry()->isPast())
            || in_array($p->pickup_authorization_status, ['pending', 'rejected'], true)) {
            return null;
        }

        return $p->getOrCreateScanToken();
    }
}
