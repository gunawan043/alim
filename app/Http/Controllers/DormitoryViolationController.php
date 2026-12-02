<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Http\Requests\Dormitory\StoreViolationRequest;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryPointCatalog;
use App\Models\DormitoryResident;
use App\Models\DormitoryViolation;
use App\Services\Dormitory\DormitoryPointService;
use App\Services\DormitoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DormitoryViolationController extends Controller
{
    use \App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
    protected DormitoryService $service;

    public function __construct(DormitoryService $service, private readonly DormitoryPointService $pointService)
    {
        $this->service = $service;
    }

    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = DormitoryViolation::with(['student', 'room', 'recordedBy'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id);

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('violation_type', 'like', "%{$q}%")
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', "%{$q}%"))
            );
        }

        if ($request->filled('violation_category')) {
            $query->where('violation_category', $request->violation_category);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('violation_date', [$request->start_date, $request->end_date]);
        }

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->student_id);
        }

        $violations = $query->orderByDesc('violation_date')->paginate(20)->withQueryString();

        $stats = [
            'total' => DormitoryViolation::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->count(),
            'ringan' => DormitoryViolation::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('violation_category', 'ringan')->count(),
            'sedang' => DormitoryViolation::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('violation_category', 'sedang')->count(),
            'berat' => DormitoryViolation::where('dormitory_id', $asramaUuid)->where('academic_year_id', $activeYear?->id)->where('violation_category', 'berat')->count(),
        ];

        return view('dormitory.violations.index', compact(
            'dormitory', 'violations', 'userId', 'stats', 'activeYear'
        ));
    }

    public function create(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $residents = DormitoryResident::with('student')
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->orderBy('room_id')
            ->get();

        $catalogs = DormitoryPointCatalog::query()
            ->active()
            ->kind('violation')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        return view('dormitory.violations.create', compact('dormitory', 'residents', 'userId', 'activeYear', 'catalogs'));
    }

    public function store(StoreViolationRequest $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $data = $request->validated();
        $sendNotification = $request->boolean('send_notification', true);
        unset($data['send_notification']);

        $this->assertDormitoryResident($asramaUuid, $data['student_id'], $activeYear->id);

        $catalog = DormitoryPointCatalog::query()
            ->active()
            ->kind('violation')
            ->findOrFail($data['point_catalog_id']);

        // Katalog adalah sumber kebenaran; input manual hanya fallback lama.
        $data['violation_type'] = $catalog->name;
        $data['violation_category'] = $catalog->severityCategory();
        $data['points'] = (int) $catalog->points_min;
        $data['dormitory_id'] = $asramaUuid;
        $data['academic_year_id'] = $activeYear->id;
        $data['recorded_by'] = auth()->id();

        $violation = TransaksiKunci::jalankan(function () use ($data) {
            return DormitoryViolation::create($data);
        });

        // Tulis ledger + jalankan aturan ambang + notifikasi petugas asrama.
        $this->pointService->recordViolation($violation);

        // Notifikasi ke wali bersifat opsional per input.
        if ($sendNotification) {
            $this->service->notifyMahromOnViolation($violation);
        }

        return redirect()->route('user.asrama.violations.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with('success', $sendNotification
                ? 'Pelanggaran berhasil dicatat dan notifikasi ke wali telah dikirim.'
                : 'Pelanggaran berhasil dicatat tanpa mengirim notifikasi.');
    }

    public function show(Request $request, string $userId, string $asramaUuid, string $violationUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $violation = DormitoryViolation::with(['student', 'room', 'recordedBy', 'witness', 'pointCatalog', 'pointRule'])
            ->where('dormitory_id', $asramaUuid)
            ->findOrFail($violationUuid);

        return view('dormitory.violations.show', compact('dormitory', 'violation', 'userId'));
    }

    public function notifyParent(Request $request, string $userId, string $asramaUuid, string $violationUuid)
    {
        $violation = DormitoryViolation::where('dormitory_id', $asramaUuid)->findOrFail($violationUuid);

        if ($violation->parent_notified_at) {
            return back()->with('info', 'Notifikasi sudah pernah dikirim.');
        }

        $violation->update(['parent_notified_at' => now()]);

        // Kirim notifikasi via service
        $this->service->notifyMahromOnViolation($violation);

        return back()->with('success', 'Notifikasi ke wali berhasil dikirim.');
    }

    /**
     * Global list — system-wide violations for the dashboard "Lihat Semua" link.
     */
    public function allViolations(Request $request)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = DormitoryViolation::with(['student', 'room', 'dormitory', 'recordedBy'])
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
            ->orderByDesc('violation_date');

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('violation_type', 'like', "%{$q}%")
                ->orWhereHas('student', fn ($st) => $st->where('name', 'like', "%{$q}%"))
                ->orWhereHas('dormitory', fn ($dm) => $dm->where('name', 'like', "%{$q}%"))
            );
        }

        if ($request->filled('violation_category')) {
            $query->where('violation_category', $request->violation_category);
        }

        $violations = $query->paginate(20)->withQueryString();

        return view('system.violations.index', [
            'violations' => $violations,
            'activeYear' => $activeYear,
            'dormitories' => Dormitory::select('id', 'name')->orderBy('name')->get(),
            'stats' => [
                'total' => DormitoryViolation::when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))->count(),
                'ringan' => DormitoryViolation::when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))->where('violation_category', 'ringan')->count(),
                'sedang' => DormitoryViolation::when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))->where('violation_category', 'sedang')->count(),
                'berat' => DormitoryViolation::when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))->where('violation_category', 'berat')->count(),
            ],
        ]);
    }
}
