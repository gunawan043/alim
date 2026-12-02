<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Http\Requests\Dormitory\StoreRoomMoveRequest;
use App\Models\AcademicYear;
use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryRoomMove;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DormitoryRoomMoveController extends Controller
{
    use \App\Http\Controllers\Concerns\ValidatesDormitoryOwnership;
    /**
     * GET /{userId}/asrama/{asramaUuid}/mutasi-kamar
     */
    public function index(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = DormitoryRoomMove::with(['student.currentClassHistory.studyGroup.gradeLevel', 'fromRoom', 'toRoom', 'approvedBy'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id);

        if ($request->filled('status')) {
            $query->where('approval_status', $request->status);
        }

        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->whereHas('student', fn ($st) => $st->where('name', 'like', "%{$q}%"))
            );
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('move_date', [$request->start_date, $request->end_date]);
        }

        $roomMoves = $query->orderByDesc('move_date')->paginate(20)->withQueryString();

        $stats = [
            'pending' => DormitoryRoomMove::where('dormitory_id', $asramaUuid)->where('approval_status', 'pending')->count(),
            'approved' => DormitoryRoomMove::where('dormitory_id', $asramaUuid)->where('approval_status', 'approved')->count(),
            'rejected' => DormitoryRoomMove::where('dormitory_id', $asramaUuid)->where('approval_status', 'rejected')->count(),
        ];

        return view('dormitory.room-moves.index', [
            'dormitory' => $dormitory,
            'roomMoves' => $roomMoves,
            'userId' => $userId,
            'stats' => $stats,
            'activeYear' => $activeYear,
        ]);
    }

    /**
     * GET /{userId}/asrama/{asramaUuid}/mutasi-kamar/aju
     */
    public function create(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $residents = DormitoryResident::with(['student.currentClassHistory.studyGroup.gradeLevel', 'room'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear?->id)
            ->where('is_active', true)
            ->orderBy('room_id')
            ->get();

        $rooms = DormitoryRoom::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return view('dormitory.room-moves.create', compact('dormitory', 'residents', 'rooms', 'userId', 'activeYear'));
    }

    /**
     * POST /{userId}/asrama/{asramaUuid}/mutasi-kamar
     */
    public function store(StoreRoomMoveRequest $request, string $userId, string $asramaUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        $data = $request->validated();

        // Cek apakah student adalah resident aktif
        $resident = DormitoryResident::where('student_id', $data['student_id'])
            ->where('dormitory_id', $asramaUuid)
            ->where('academic_year_id', $activeYear->id)
            ->where('is_active', true)
            ->first();

        if (! $resident) {
            return back()->withInput()->withErrors(['student_id' => 'Santri ini bukan penghuni aktif asrama.']);
        }

        if ((string) $resident->room_id !== (string) $data['from_room_id']) {
            return back()->withInput()->withErrors(['from_room_id' => 'Kamar asal tidak sesuai dengan kamar santri saat ini.']);
        }

        $this->assertDormitoryRoom($asramaUuid, $data['from_room_id']);
        $toRoom = $this->assertDormitoryRoom($asramaUuid, $data['to_room_id']);

        // Cek kapasitas dan buat record dalam transaction
        $roomMove = TransaksiKunci::jalankan(function () use ($data, $asramaUuid, $activeYear, $toRoom) {
            $currentOccupancy = DormitoryResident::where('room_id', $data['to_room_id'])
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->count();

            if ($currentOccupancy >= $toRoom->capacity) {
                throw new \InvalidArgumentException('Kamar tujuan sudah penuh (kapasitas: '.$toRoom->capacity.').');
            }

            $data['dormitory_id'] = $asramaUuid;
            $data['academic_year_id'] = $activeYear->id;
            $data['approval_status'] = 'pending';
            $data['move_type'] = $data['move_type'] ?? 'rotasi';

            return DormitoryRoomMove::create($data);
        });

        return redirect()->route('user.asrama.room-moves.show', [
            'userId' => $userId, 'asramaUuid' => $asramaUuid, 'moveUuid' => $roomMove->id,
        ])->with('success', 'Permintaan mutasi kamar berhasil diajukan.');
    }

    /**
     * GET /{userId}/asrama/{asramaUuid}/mutasi-kamar/{moveUuid}
     */
    public function show(Request $request, string $userId, string $asramaUuid, string $moveUuid)
    {
        $dormitory = Dormitory::findOrFail($asramaUuid);
        $move = DormitoryRoomMove::with(['student', 'fromRoom', 'toRoom', 'approvedBy', 'dormitory'])
            ->where('dormitory_id', $asramaUuid)
            ->findOrFail($moveUuid);

        return view('dormitory.room-moves.show', compact('dormitory', 'move', 'userId'));
    }

    /**
     * POST approve mutasi kamar
     */
    public function approve(Request $request, string $userId, string $asramaUuid, string $moveUuid)
    {
        $move = DormitoryRoomMove::where('dormitory_id', $asramaUuid)->findOrFail($moveUuid);
        $activeYear = AcademicYear::where('is_active', true)->firstOrFail();

        abort_if($move->approval_status !== 'pending', 403, 'Mutasi ini sudah diproses.');

        TransaksiKunci::jalankan(function () use ($move, $activeYear) {
            $toRoom = \App\Models\DormitoryRoom::findOrFail($move->to_room_id);
            $occupancy = DormitoryResident::where('room_id', $toRoom->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->count();

            abort_if($toRoom->capacity > 0 && $occupancy >= $toRoom->capacity, 422, 'Kamar tujuan sudah penuh.');

            $nextBed = (int) DormitoryResident::where('room_id', $toRoom->id)
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->max('bed_number') + 1;

            $move->update([
                'approval_status' => 'approved',
                'approved_by' => auth()->id(),
            ]);

            DormitoryResident::where('student_id', $move->student_id)
                ->where('dormitory_id', $move->dormitory_id)
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->update(['room_id' => $move->to_room_id, 'bed_number' => $nextBed]);
        });

        \App\Services\Dormitory\DormitoryAudit::log('DORMITORY_ROOM_MOVE_APPROVED', 'dormitory_room_moves', $move->id);

        return back()->with('success', 'Mutasi kamar disetujui dan kamar minimalis telah diperbarui.');
    }

    /**
     * POST reject mutasi kamar
     */
    public function reject(Request $request, string $userId, string $asramaUuid, string $moveUuid)
    {
        $move = DormitoryRoomMove::where('dormitory_id', $asramaUuid)->findOrFail($moveUuid);

        $move->update([
            'approval_status' => 'rejected',
            'approved_by' => auth()->id(),
            'notes' => $request->notes ?? $move->notes,
        ]);

        \App\Services\Dormitory\DormitoryAudit::log('DORMITORY_ROOM_MOVE_REJECTED', 'dormitory_room_moves', $move->id);

        return back()->with('success', 'Mutasi kamar ditolak.');
    }
}
