<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Http\Requests\Dormitory\StoreRoomRequest;
use App\Models\Dormitory;
use App\Models\DormitoryPermit;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\Student;
use App\Models\User;
use App\Services\Asrama\RoomSupervisorService;
use Illuminate\Http\Request;

class DormitoryRoomController extends Controller
{
    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);

        $query = DormitoryRoom::with(['wing', 'residents.student.currentClassHistory.studyGroup.gradeLevel', 'activeSupervisor.user'])
            ->with(['residents.student' => fn ($q) => $q->withoutGlobalScope('school_context')])
            ->where('dormitory_id', $asramaUuid);

        if ($request->filled('wing_id')) {
            $query->where('wing_id', $request->wing_id);
        }
        if ($request->filled('search')) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$request->search}%")
                ->orWhere('code', 'like', "%{$request->search}%")
            );
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $rooms = $query->orderBy('code')->paginate(15)->withQueryString();

        $wings = DormitoryWing::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->orderBy('name')->get();

        $occupied = DormitoryRoom::where('dormitory_id', $asramaUuid)
            ->whereHas('residents', fn ($q) => $q->where('is_active', true))
            ->withCount(['residents as active_residents_count' => fn ($q) => $q->where('is_active', true)])
            ->get()
            ->sum('active_residents_count');

        $totalCapacity = DormitoryRoom::where('dormitory_id', $asramaUuid)->sum('capacity');

        // Data untuk modal "Tambah Kamar" pada halaman daftar.
        $waliKamarCandidates = User::query()
            ->when($dormitory->work_unit_id, fn ($q) => $q->whereHas('workUnits', fn ($qq) => $qq->where('gtk_work_unit.work_unit_id', $dormitory->work_unit_id)))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('dormitory.rooms.index', compact('dormitory', 'rooms', 'wings', 'userId', 'occupied', 'totalCapacity', 'waliKamarCandidates'));
    }

    /**
     * Halaman PENEMPATAN KAMAR: alur tarik data santri belum berkamar →
     * pilih kamar → tempatkan; serta kelola penghuni per kamar.
     */
    public function placement(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = \App\Models\Dormitory::findOrFail($asramaUuid);

        $rooms = \App\Models\DormitoryRoom::with([
                'wing:id,name',
                'residents' => function ($q) {
                    $q->where('is_active', true)
                        ->with([
                            'student' => fn ($sq) => $sq->withoutGlobalScope('school_context')->select('id', 'name', 'nisn', 'nis', 'gender'),
                            'student.currentClassHistory.studyGroup.gradeLevel',
                        ]);
                },
                'leaders' => fn ($q) => $q->with(['student' => fn ($sq) => $sq->withoutGlobalScope('school_context')->select('id', 'name')]),
            ])
            ->where('dormitory_id', $asramaUuid)
            ->orderBy('code')
            ->get();

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        $assignedIds = \App\Models\DormitoryResident::where('is_active', true)
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->pluck('student_id');

        $belumBerkamar = \App\Models\Student::withoutGlobalScope('school_context')->where('school_id', $dormitory->school_id)
            ->where('status', 'active')
            ->whereNotIn('id', $assignedIds)
            ->where(fn ($q) => $q->where('boarding_status', 'boarding')->orWhereNull('boarding_status'))
            ->when(in_array($dormitory->gender, ['putra', 'putri'], true),
                fn ($q) => $q->where('gender', $dormitory->gender === 'putra' ? 'L' : 'P'))
            ->count();

        return view('dormitory.rooms.placement', [
            'userId' => $userId,
            'dormitory' => $dormitory,
            'rooms' => $rooms,
            'belumBerkamar' => $belumBerkamar,
        ]);
    }

    public function create(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);

        $wings = DormitoryWing::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->orderBy('name')->get();

        $waliKamarCandidates = User::query()
            ->when($dormitory->work_unit_id, fn ($q) => $q->whereHas('workUnits', fn ($qq) => $qq->where('gtk_work_unit.work_unit_id', $dormitory->work_unit_id)))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('dormitory.rooms.create', compact('dormitory', 'wings', 'waliKamarCandidates', 'userId'));
    }

    public function store(StoreRoomRequest $request, string $userId, string $asramaUuid, RoomSupervisorService $service)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);

        $data = $request->validated();

        try {
            $room = \TransaksiKunci::jalankan(function () use ($request, $asramaUuid, $dormitory, $data, $service) {
                $payload = $data;
                $payload['dormitory_id'] = $asramaUuid;
                $payload['is_active'] = $request->boolean('is_active', true);
                // Kolom gender kamar hanya menerima putra/putri.
                $payload['gender'] = in_array($dormitory->gender, ['putra', 'putri'], true) ? $dormitory->gender : 'putra';
                // floor NOT NULL: ikuti lantai blok bila tidak diisi.
                $payload['floor'] = $this->resolveFloor($payload['floor'] ?? null, $payload['wing_id'] ?? null);

                $waliKamarUserId = $payload['wali_kamar_user_id'];
                unset($payload['wali_kamar_user_id']);

                $room = DormitoryRoom::create($payload);

                $service->assign(
                    userId: $waliKamarUserId,
                    roomId: $room->id,
                    actorId: $request->user()?->id,
                );

                return $room;
            });
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Gagal menyimpan kamar: '.$e->getMessage());
        }

        return redirect()->route('user.asrama.rooms.show', [
            'userId' => $userId,
            'asramaUuid' => $asramaUuid,
            'roomUuid' => $room->id,
        ])->with('success', 'Kamar berhasil disimpan.');
    }

    /**
     * Lantai kamar wajib terisi (kolom NOT NULL). Bila pengguna mengosongkan,
     * pakai lantai blok tempat kamar berada, lalu fallback ke 1.
     */
    private function resolveFloor($floor, ?string $wingId): int
    {
        if ($floor !== null && $floor !== '') {
            return (int) $floor;
        }

        $wingFloor = $wingId ? DormitoryWing::whereKey($wingId)->value('floor') : null;

        return $wingFloor !== null ? (int) $wingFloor : 1;
    }

    public function show(string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = DormitoryRoom::with([
            'dormitory',
            'wing',
            'residents' => fn ($q) => $q->where('is_active', true)->with([
                'student' => fn ($sq) => $sq->withoutGlobalScope('school_context'),
                'student.currentClassHistory.studyGroup.gradeLevel',
            ]),
            'supervisors' => fn ($q) => $q->with('user')->orderByDesc('start_date'),
            'activeSupervisor.user',
        ])->where('dormitory_id', $asramaUuid)
            ->findOrFail($roomUuid);

        $dormitory = $room->dormitory;
        $activeResidents = $room->residents;

        $residentIds = $activeResidents->pluck('student_id')->all();

        $activePermits = DormitoryPermit::with(['student' => fn ($sq) => $sq->withoutGlobalScope('school_context')])
            ->whereIn('student_id', $residentIds)
            ->whereIn('status', ['approved', 'picked_up', 'overdue'])
            ->whereNull('actual_return_datetime')
            ->get()
            ->keyBy('student_id');

        // Hanya izin yang benar-benar sudah keluar yang mengurangi hunian.
        $outPermitIds = $activePermits
            ->filter(fn ($permit) => in_array($permit->status, ['picked_up', 'overdue'], true))
            ->keys();

        $stats = [
            'total_residents' => $activeResidents->count(),
            'capacity' => $room->capacity,
            'occupancy_rate' => $room->capacity > 0
                ? round($activeResidents->count() / $room->capacity * 100, 1)
                : 0,
            'on_permit' => $outPermitIds->count(),
            'in_dormitory' => $activeResidents->count() - $outPermitIds->count(),
        ];

        return view('dormitory.rooms.show', compact('room', 'dormitory', 'userId', 'stats', 'activeResidents', 'activePermits'));
    }

    public function edit(string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->findOrFail($roomUuid);
        $dormitory = Dormitory::findOrFail($asramaUuid);

        $wings = DormitoryWing::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->orderBy('name')->get();

        return view('dormitory.rooms.edit', compact('room', 'dormitory', 'wings', 'userId'));
    }

    public function update(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->findOrFail($roomUuid);

        $data = $request->validate([
            'wing_id' => 'nullable|exists:dormitory_wings,id',
            'code' => 'required|string|max:20|unique:dormitory_rooms,code,'.$roomUuid,
            'name' => 'nullable|string|max:100',
            'floor' => 'nullable|integer|min:0',
            'capacity' => 'nullable|integer|min:1',
            'room_type' => 'nullable|in:reguler,khusus,isolasi,musyrif',
            'facility_notes' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        // floor NOT NULL: ikuti lantai blok bila tidak diisi.
        $data['floor'] = $this->resolveFloor($data['floor'] ?? null, $data['wing_id'] ?? $room->wing_id);
        $room->update($data);

        return redirect()->route('user.asrama.rooms.show', [
            'userId' => $userId,
            'asramaUuid' => $asramaUuid,
            'roomUuid' => $roomUuid,
        ])->with('success', 'Kamar berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->findOrFail($roomUuid);
        $room->delete();

        return redirect()->route('user.asrama.rooms.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            ->with('success', 'Kamar berhasil dihapus.');
    }
}
