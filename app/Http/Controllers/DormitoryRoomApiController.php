<?php

namespace App\Http\Controllers;

use App\Support\ResidentMove;
use App\Support\TransaksiKunci;

use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DormitoryRoomApiController extends Controller
{
    /**
     * Get residents in the same dormitory but NOT yet in this room.
     * (unassigned to this specific room — they may be in another room or no room yet)
     */
    /**
     * TARIK DATA (ala Dapodik): santri aktif berkategori boarding yang BELUM
     * memiliki kamar di asrama ini — siap ditempatkan.
     */
    public function pullableStudents(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = \App\Models\Dormitory::find($asramaUuid);

        if (! $dormitory) {
            return response()->json(['success' => false, 'message' => 'Asrama tidak ditemukan.'], 404);
        }

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        // Santri yang sudah punya kamar aktif (di asrama mana pun pada TA aktif).
        $assignedIds = \App\Models\DormitoryResident::query()
            ->where('is_active', true)
            ->whereNotNull('room_id')
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->pluck('student_id');

        $query = \App\Models\Student::withoutGlobalScope('school_context')
            ->where('school_id', $dormitory->school_id)
            ->where('status', 'active')
            ->whereNotIn('id', $assignedIds)
            ->where(function ($q) {
                $q->where('boarding_status', 'boarding')
                    ->orWhereNull('boarding_status'); // belum ditentukan → ikut ditarik
            });

        // Cocokkan gender: putra ↔ L, putri ↔ P.
        if (in_array($dormitory->gender, ['putra', 'putri'], true)) {
            $query->where('gender', $dormitory->gender === 'putra' ? 'L' : 'P');
        }

        if ($request->filled('q')) {
            $needle = $request->q;
            $query->where(fn ($q) => $q->where('name', 'like', "%{$needle}%")
                ->orWhere('nisn', 'like', "%{$needle}%")
                ->orWhere('nis', 'like', "%{$needle}%"));
        }

        $students = $query
            ->with(['currentClassHistory.studyGroup.gradeLevel'])
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'nisn', 'nis', 'gender']);

        return response()->json([
            'success' => true,
            'count' => $students->count(),
            'students' => $students->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'gender' => $s->gender,
                'class_name' => $s->class_name,
            ])->values(),
        ]);
    }

    /**
     * Kode gender santri yang diizinkan untuk sebuah asrama.
     * Asrama `putra` → hanya L, `putri` → hanya P, campuran → null (keduanya).
     */
    private function dormitoryGenderCode(?Dormitory $dormitory): ?string
    {
        return match ($dormitory?->gender) {
            'putra' => 'L',
            'putri' => 'P',
            default => null,
        };
    }

    /**
     * Tempatkan santri (hasil tarik data) ke kamar — satu atau massal.
     */
    public function assignStudents(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = \App\Models\DormitoryRoom::where('dormitory_id', $asramaUuid)->find($roomUuid);

        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
        ]);

        $dormitory = \App\Models\Dormitory::find($asramaUuid);

        // Penempatan TERKUNCI pada satuan pendidikan asrama.
        $validIds = \App\Models\Student::withoutGlobalScope('school_context')->whereIn('id', $data['student_ids'])
            ->where('school_id', $dormitory?->school_id)
            ->pluck('id')
            ->all();

        if (count($validIds) !== count($data['student_ids'])) {
            return response()->json([
                'success' => false,
                'message' => 'Terdapat santri dari satuan pendidikan lain — asrama ini hanya untuk '
                    .($dormitory?->school?->name ?? 'satuan pendidikan terkait').'.',
            ], 422);
        }

        // Validasi gender sesuai asrama/kamar.
        $expected = match ($room->gender ?? $dormitory?->gender) {
            'putra' => 'L',
            'putri' => 'P',
            default => null,
        };

        if ($expected) {
            $salah = \App\Models\Student::withoutGlobalScope('school_context')->whereIn('id', $data['student_ids'])
                ->where('gender', '<>', $expected)->exists();

            if ($salah) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terdapat santri dengan gender tidak sesuai untuk asrama ini.',
                ], 422);
            }
        }

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        if (! $activeYearId) {
            return response()->json(['success' => false, 'message' => 'Tidak ada tahun ajaran aktif.'], 422);
        }

        $capacity = (int) ($room->capacity ?? 0);
        $used = \App\Models\DormitoryResident::where('room_id', $room->id)->where('is_active', true)->count();
        $available = max(0, $capacity - $used);

        if (count($data['student_ids']) > $available) {
            return response()->json([
                'success' => false,
                'message' => "Kapasitas kamar tersisa {$available} ranjang (kapasitas {$capacity}, terisi {$used}).",
            ], 422);
        }

        $placed = 0;

        TransaksiKunci::jalankan(function () use ($data, $room, $asramaUuid, $activeYearId, &$placed) {
            $nextBed = ((int) \App\Models\DormitoryResident::where('room_id', $room->id)->max('bed_number')) + 1;

            foreach ($data['student_ids'] as $studentId) {
                $existing = \App\Models\DormitoryResident::where('student_id', $studentId)
                    ->where('is_active', true)
                    ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                    ->first();

                if ($existing) {
                    // Sudah punya kamar → lewati; tanpa kamar → tempatkan sekarang.
                    if ($existing->room_id) { continue; }

                    $existing->update([
                        'room_id' => $room->id,
                        'bed_number' => $nextBed,
                        'check_in_date' => $existing->check_in_date ?: now()->toDateString(),
                    ]);

                    $nextBed++;
                    $placed++;
                    continue;
                }

                \App\Models\DormitoryResident::create([
                    'student_id' => $studentId,
                    'room_id' => $room->id,
                    'dormitory_id' => $asramaUuid,
                    'academic_year_id' => $activeYearId,
                    'bed_number' => $nextBed,
                    'is_active' => true,
                    'check_in_date' => now()->toDateString(),
                ]);

                $nextBed++;
                $placed++;
            }
        });

        return response()->json([
            'success' => true,
            'placed' => $placed,
            'message' => "{$placed} santri berhasil ditempatkan di kamar {$room->name}.",
        ]);
    }

    /**
     * Santri yang bisa ditarik ke kamar ini: seluruh santri aktif dari satuan
     * pendidikan asrama ini — belum harus warga asrama. Penempatan kamar
     * dilakukan oleh bulkAddResidents().
     */
    public function availableResidents(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->find($roomUuid);
        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $dormitory = \App\Models\Dormitory::find($asramaUuid);
        if (! $dormitory?->school_id) {
            return response()->json([
                'success' => false,
                'message' => 'Asrama ini belum dikaitkan dengan satuan pendidikan.',
            ], 422);
        }

        // Santri yang sudah menempati kamar ini (jangan ditawarkan lagi).
        $assignedInRoomIds = DormitoryResident::where('room_id', $roomUuid)
            ->where('is_active', true)
            ->pluck('student_id');

        $query = \App\Models\Student::withoutGlobalScope('school_context')
            ->where('school_id', $dormitory->school_id)
            ->where('status', 'active')
            ->whereNotIn('id', $assignedInRoomIds)
            ->with(['currentClassHistory.studyGroup.gradeLevel']);

        // Pertahanan berlapis: kamar/asrama putra hanya menampilkan santri L, dst.
        if ($genderCode = $this->dormitoryGenderCode($dormitory)) {
            $query->where('gender', $genderCode);
        }

        if ($request->filled('q')) {
            $needle = $request->q;
            $query->where(fn ($sq) => $sq
                ->where('name', 'like', '%'.$needle.'%')
                ->orWhere('nisn', 'like', '%'.$needle.'%')
                ->orWhere('nis', 'like', '%'.$needle.'%')
            );
        }

        $students = $query->orderBy('name')->get(['id', 'name', 'nisn', 'nis', 'gender']);

        $data = $students->map(fn ($s) => [
            // id = id santri; dipakai apa adanya oleh bulkAddResidents().
            'id' => $s->id,
            'student_id' => $s->id,
            'student_name' => $s->name,
            'nisn' => $s->nisn ?? '-',
            'nis' => $s->nis ?? '-',
            'class_name' => $s->class_name ?? '-',
            'gender' => $s->gender ?? '-',
        ])->values();

        return response()->json([
            'success' => true,
            'school' => $dormitory->school?->name,
            'data' => $data,
        ]);
    }

    /**
     * Add a resident to a room.
     */
    public function addResident(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $request->validate([
            'resident_id' => 'required|exists:dormitory_residents,id',
        ]);

        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->find($roomUuid);
        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $resident = DormitoryResident::where('id', $request->resident_id)
            ->where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->first();

        if (! $resident) {
            return response()->json(['success' => false, 'message' => 'Penghuni tidak ditemukan.'], 404);
        }

        $added = false;
        $message = '';

        // Deactivate previous room assignment and assign to this room in a transaction
        TransaksiKunci::jalankan(function () use ($resident, $roomUuid, $room, &$added, &$message) {
            // Check capacity inside transaction to prevent race condition
            $currentCount = DormitoryResident::where('room_id', $roomUuid)->where('is_active', true)->count();
            if ($currentCount >= $room->capacity) {
                $message = "Kamar {$room->code} sudah penuh ({$room->capacity} penghuni).";
                throw new \Exception($message);
            }

            DormitoryResident::where('student_id', $resident->student_id)
                ->where('dormitory_id', $resident->dormitory_id)
                ->where('is_active', true)
                ->where('id', '!=', $resident->id)
                ->update(['is_active' => false]);

            $resident->update(['room_id' => $roomUuid, 'is_active' => true]);
            $added = true;
        });

        if (! $added) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Penghuni berhasil dimasukkan ke kamar {$room->code}.",
            'data' => $resident,
        ]);
    }

    /**
     * Bulk add residents to a room.
     */
    public function bulkAddResidents(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
        ], [
            'student_ids.required' => 'Pilih minimal satu santri.',
            'student_ids.*.exists' => 'ID santri tidak valid.',
        ]);

        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->find($roomUuid);
        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $dormitory = \App\Models\Dormitory::find($asramaUuid);
        if (! $dormitory?->school_id) {
            return response()->json([
                'success' => false,
                'message' => 'Asrama ini belum dikaitkan dengan satuan pendidikan.',
            ], 422);
        }

        $academicYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        // Kunci satuan pendidikan + gender: hanya santri sah yang boleh ditarik.
        $eligible = \App\Models\Student::withoutGlobalScope('school_context')->whereIn('id', $request->student_ids)
            ->where('school_id', $dormitory->school_id)
            ->where('status', 'active')
            ->when($this->dormitoryGenderCode($dormitory),
                fn ($q, $code) => $q->where('gender', $code));

        $eligibleStudents = $eligible->get(['id', 'gender']);

        if ($eligibleStudents->count() !== count($request->student_ids)) {
            return response()->json([
                'success' => false,
                'message' => 'Terdapat santri di luar satuan pendidikan/gender asrama ini.',
            ], 422);
        }

        $added = 0;
        $skipped = 0;
        $fullMessage = '';

        foreach ($eligibleStudents as $student) {
            $tryAdd = false;

            try {
                TransaksiKunci::jalankan(function () use ($student, $roomUuid, $room, $asramaUuid, $academicYearId, &$tryAdd) {
                    $currentCount = DormitoryResident::where('room_id', $roomUuid)->where('is_active', true)->count();
                    if ($currentCount >= $room->capacity) {
                        throw new \RuntimeException("Kamar {$room->code} sudah penuh ({$room->capacity} penghuni).");
                    }

                    // Sudah penghuni aktif asrama ini → cukup pindahkan kamarnya.
                    $resident = DormitoryResident::where('student_id', $student->id)
                        ->where('dormitory_id', $asramaUuid)
                        ->where('is_active', true)
                        ->first();

                    if ($resident) {
                        $resident->update(['room_id' => $roomUuid]);
                        $tryAdd = true;

                        return;
                    }

                    // Penghuni aktif asrama lain pada TA yang sama → tolak,
                    // sama seperti form pendaftaran penghuni.
                    $otherDormitory = DormitoryResident::where('student_id', $student->id)
                        ->where('academic_year_id', $academicYearId)
                        ->where('is_active', true)
                        ->exists();

                    if ($otherDormitory) {
                        throw new \RuntimeException(
                            'Santri sudah tercatat sebagai penghuni aktif di asrama lain pada tahun ajaran ini.'
                        );
                    }

                    DormitoryResident::create([
                        'student_id' => $student->id,
                        'dormitory_id' => $asramaUuid,
                        'room_id' => $roomUuid,
                        'academic_year_id' => $academicYearId,
                        'is_active' => true,
                        'check_in_date' => now()->toDateString(),
                    ]);

                    $tryAdd = true;
                });
            } catch (\RuntimeException $e) {
                $fullMessage = $e->getMessage();
            }

            if ($tryAdd) {
                $added++;
            } else {
                $skipped++;
            }
        }

        $msg = $added > 0
            ? "{$added} santri berhasil ditarik ke kamar {$room->code}."
            : ($fullMessage !== '' ? $fullMessage : 'Tidak ada santri yang bisa ditambahkan.');

        if ($skipped > 0 && $added > 0) {
            $msg .= " {$skipped} sisa tidak tertampung karena kamar sudah penuh.";
        }

        return response()->json([
            'success' => $added > 0,
            'message' => $msg,
        ], $added > 0 ? 200 : 422);
    }

    /**
     * Wizard "Cari Ketua Kamar".
     *
     * Berbeda dengan Tarik Data Santri (yang terkunci pada satuan pendidikan
     * asrama), ketua kamar boleh berasal dari satuan pendidikan lain. Yang
     * tetap dijaga: satuan pendidikan asrama ini sendiri TIDAK ditawarkan —
     * santri sekolah ini masuk kamar lewat Tarik Data, bukan lewat ketua.
     * Gender asrama tetap menjadi batas keras.
     */
    public function searchRoomLeaderCandidates(Request $request, string $userId, string $asramaUuid)
    {
        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->find($request->route('roomUuid'));
        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $needle = trim((string) $request->input('q'));
        if (mb_strlen($needle) < 3) {
            return response()->json([
                'success' => true,
                'students' => [],
                'message' => 'Tulis minimal 3 huruf nama atau NISN untuk mencari.',
            ]);
        }

        $dormitory = \App\Models\Dormitory::with('school:id,name')->find($asramaUuid);

        $alreadyInRoom = DormitoryResident::query()
            ->where('room_id', $room->id)
            ->where('is_active', true)
            ->pluck('student_id');

        // Ketua boleh lintas satuan pendidikan, jadi scope school_context harus dilepas.
        $query = \App\Models\Student::withoutGlobalScope('school_context')
            ->where('status', 'active')
            ->whereNotIn('id', $alreadyInRoom)
            ->where(function ($q) use ($dormitory) {
                // Satuan pendidikan lain saja.
                if ($dormitory?->school_id) {
                    $q->where(function ($qq) use ($dormitory) {
                        $qq->whereNull('school_id')
                            ->orWhere('school_id', '<>', $dormitory->school_id);
                    });
                }
            })
            ->where(fn ($q) => $q->where('name', 'like', "%{$needle}%")
                ->orWhere('nisn', 'like', "%{$needle}%")
                ->orWhere('nis', 'like', "%{$needle}%"));

        if ($genderCode = $this->dormitoryGenderCode($dormitory)) {
            $query->where('gender', $genderCode);
        }

        // Status penempatan tiap santri agar wali asrama tahu sebelum memilih.
        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');
        $placements = DormitoryResident::query()
            ->where('is_active', true)
            ->whereIn('student_id', (clone $query)->select('id'))
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->with(['dormitory:id,name', 'room:id,name,code'])
            ->get()
            ->keyBy('student_id');

        $students = $query
            ->with(['school:id,name', 'currentClassHistory.studyGroup.gradeLevel'])
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'nisn', 'nis', 'gender', 'school_id']);

        return response()->json([
            'success' => true,
            'dormitory_school' => $dormitory?->school?->name,
            'students' => $students->map(function ($s) use ($placements, $asramaUuid) {
                $placement = $placements->get($s->id);
                $sameDorm = $placement && (string) $placement->dormitory_id === (string) $asramaUuid;

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'nis' => $s->nis,
                    'nisn' => $s->nisn,
                    'gender' => $s->gender,
                    'class_name' => $s->class_name,
                    'school_name' => $s->school?->name,
                    'placement' => $placement
                        ? ($sameDorm
                            ? 'Sudah di asrama ini' . ($placement->room ? ' · ' . ($placement->room->name ?: $placement->room->code) : '')
                            : 'Di ' . ($placement->dormitory?->name ?? 'asrama lain'))
                        : 'Belum berkamar',
                    'in_this_dormitory' => (bool) $sameDorm,
                ];
            })->values(),
        ]);
    }

    /**
     * Tetapkan santri (boleh dari satuan pendidikan lain) sebagai ketua kamar.
     * Ketua otomatis menjadi penghuni kamar ini, jadi kapasitas ranjang tetap
     * dihitung dan gender harus sesuai.
     */
    public function assignRoomLeader(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $data = $request->validate([
            'student_id' => 'required|exists:students,id',
        ], [
            'student_id.required' => 'Pilih santri yang akan dijadikan ketua kamar.',
        ]);

        $room = DormitoryRoom::where('dormitory_id', $asramaUuid)->find($roomUuid);
        if (! $room) {
            return response()->json(['success' => false, 'message' => 'Kamar tidak ditemukan.'], 404);
        }

        $dormitory = \App\Models\Dormitory::with('school:id,name')->find($asramaUuid);
        if (! $dormitory) {
            return response()->json(['success' => false, 'message' => 'Asrama tidak ditemukan.'], 404);
        }

        $student = \App\Models\Student::withoutGlobalScope('school_context')->find($data['student_id']);
        if (! $student || $student->status !== 'active') {
            return response()->json(['success' => false, 'message' => 'Santri tidak aktif.'], 422);
        }

        if ($dormitory->school_id && (string) $student->school_id === (string) $dormitory->school_id) {
            return response()->json([
                'success' => false,
                'message' => 'Santri '.($dormitory->school->name ?? 'satuan pendidikan ini').' ditempatkan lewat Tarik Data Santri, bukan sebagai ketua kamar.',
            ], 422);
        }

        $genderCode = $this->dormitoryGenderCode($dormitory);
        if ($genderCode && $student->gender !== $genderCode) {
            return response()->json([
                'success' => false,
                'message' => 'Gender santri tidak sesuai dengan asrama ini.',
            ], 422);
        }

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');
        if (! $activeYearId) {
            return response()->json(['success' => false, 'message' => 'Tidak ada tahun ajaran aktif.'], 422);
        }

        try {
            TransaksiKunci::jalankan(function () use ($student, $room, $asramaUuid, $activeYearId) {
                // Cari penempatan aktif santri di asrama mana pun pada TA ini
                // (satu santri hanya punya satu baris penghuni aktif per TA).
                $resident = DormitoryResident::query()
                    ->where('student_id', $student->id)
                    ->where('is_active', true)
                    ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
                    ->first();

                if ($resident
                    && (string) $resident->room_id === (string) $room->id
                    && (string) $resident->dormitory_id === (string) $asramaUuid) {
                    $resident->update(['is_room_leader' => true]);

                    return;
                }

                if ($resident) {
                    // Sudah ada di kamar lain → pindah kamar. Mutasinya dicatat
                    // sampai ke asrama & kamar asal, tetapi langsung diterapkan:
                    // satu aksi "tetapkan ketua" tidak boleh berhenti di antrean.
                    ResidentMove::record(
                        $resident,
                        $room,
                        $asramaUuid,
                        $activeYearId,
                        'Pindah kamar untuk ditetapkan sebagai ketua kamar',
                        auth()->id()
                    );
                }

                $used = DormitoryResident::where('room_id', $room->id)->where('is_active', true)->count();
                if ($used >= (int) $room->capacity) {
                    throw new \RuntimeException("Kamar {$room->code} sudah penuh ({$room->capacity} penghuni). Jangan tetapkan ketua sebelum ada ranjang kosong.");
                }

                $nextBed = ((int) DormitoryResident::where('room_id', $room->id)->max('bed_number')) + 1;

                if ($resident) {
                    $resident->update([
                        'room_id' => $room->id,
                        'dormitory_id' => $asramaUuid,
                        'bed_number' => $nextBed,
                        'check_in_date' => $resident->check_in_date ?: now()->toDateString(),
                        'is_room_leader' => true,
                    ]);

                    return;
                }

                // Santri yang belum pernah berkamar: ditempatkan langsung.
                DormitoryResident::create([
                    'student_id' => $student->id,
                    'room_id' => $room->id,
                    'dormitory_id' => $asramaUuid,
                    'academic_year_id' => $activeYearId,
                    'bed_number' => ((int) DormitoryResident::where('room_id', $room->id)->max('bed_number')) + 1,
                    'is_active' => true,
                    'is_room_leader' => true,
                    'check_in_date' => now()->toDateString(),
                ]);
            });
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $student->name.' ditetapkan sebagai ketua kamar '.($room->name ?: $room->code).'.',
        ]);
    }

    /**
     * Lepas status ketua kamar. Santri tetap penghuni kamar.
     */
    public function releaseRoomLeader(Request $request, string $userId, string $asramaUuid, string $roomUuid, string $residentId)
    {
        $resident = DormitoryResident::query()
            ->where('id', $residentId)
            ->where('dormitory_id', $asramaUuid)
            ->where('room_id', $roomUuid)
            ->where('is_active', true)
            ->first();

        if (! $resident) {
            return response()->json(['success' => false, 'message' => 'Penghuni tidak ditemukan di kamar ini.'], 404);
        }

        $resident->update(['is_room_leader' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Status ketua kamar dilepas. Santri tetap tercatat sebagai penghuni.',
        ]);
    }

    /**
     * Remove a resident from a room (set room_id to null).
     */
    /**
     * Daftar santri AKTIF satuan pendidikan asrama + status boarding (untuk pemilihan).
     *
     * Aturan akses:
     *  - SELALU terkunci pada gender asrama (putra → L, putri → P).
     *  - Scope default `dormitory` hanya menampilkan santri yang belum berkamar
     *    di asrama mana pun + penghuni asrama ini. Santri yang sudah ditempatkan
     *    di asrama lain TIDAK ditampilkan (data lintas asrama dijaga).
     *  - Scope `all` dipakai halaman khusus "Santri Boarding" (tetap satu gender).
     */
    public function studentsStatus(Request $request, string $userId, string $asramaUuid)
    {
        $dormitory = \App\Models\Dormitory::find($asramaUuid);

        if (! $dormitory) {
            return response()->json(['success' => false, 'message' => 'Asrama tidak ditemukan.'], 404);
        }

        $genderCode = $this->dormitoryGenderCode($dormitory);
        $scope = (string) $request->input('scope', 'dormitory');

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        // Penempatan aktif per santri (dengan info asrama & kamar pemiliknya).
        $residents = DormitoryResident::query()
            ->where('is_active', true)
            ->whereNotNull('room_id')
            ->when($activeYearId, fn ($q) => $q->where('academic_year_id', $activeYearId))
            ->with(['dormitory:id,name', 'room:id,name,code'])
            ->get()
            ->keyBy('student_id');

        $assignedElsewhere = $residents
            ->filter(fn ($r) => (string) $r->dormitory_id !== (string) $dormitory->id)
            ->keys();

        $query = \App\Models\Student::withoutGlobalScope('school_context')
            ->where('school_id', $dormitory->school_id)
            ->where('status', 'active')
            ->with(['currentClassHistory.studyGroup.gradeLevel']);

        if ($genderCode) {
            // Kunci gender: tidak ada data lawan jenis pada halaman asrama ini.
            $query->where('gender', $genderCode);
        }

        if ($scope !== 'all' && $assignedElsewhere->isNotEmpty()) {
            $query->whereNotIn('id', $assignedElsewhere->all());
        }

        if ($request->filled('boarding_status')) {
            $status = (string) $request->input('boarding_status');
            if ($status === 'belum') {
                $query->whereNull('boarding_status');
            } elseif (in_array($status, ['boarding', 'non_boarding'], true)) {
                $query->where('boarding_status', $status);
            }
        }

        if ($request->filled('q')) {
            $needle = $request->input('q');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$needle}%")
                ->orWhere('nisn', 'like', "%{$needle}%")
                ->orWhere('nis', 'like', "%{$needle}%"));
        }

        $students = $query->preferredOrder()->limit(300)->get(['id', 'name', 'nis', 'nisn', 'gender', 'boarding_status']);

        $data = $students->map(function ($student) use ($residents, $dormitory) {
            $resident = $residents->get($student->id);
            $isThisDormitory = $resident && (string) $resident->dormitory_id === (string) $dormitory->id;

            return [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'gender' => $student->gender,
                'class_name' => $student->class_name,
                'boarding_status' => $student->boarding_status,
                'has_room' => $isThisDormitory,
                'room' => $isThisDormitory ? ($resident->room?->name ?? $resident->room?->code) : null,
                'other_dormitory' => ($resident && ! $isThisDormitory) ? $resident->dormitory?->name : null,
                'other_room' => ($resident && ! $isThisDormitory) ? ($resident->room?->name ?? $resident->room?->code) : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'scope' => $scope,
            'gender' => $genderCode,
            'students' => $data,
        ]);
    }

    /**
     * Tetapkan status boarding massal (boarding / non-boarding) —
     * fitur pemilihan santri yang tinggal di asrama atau tidak.
     */
    public function updateBoardingStatus(Request $request, string $userId, string $asramaUuid)
    {
        $data = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'exists:students,id',
            'status' => 'required|in:boarding,non_boarding',
        ]);

        $dormitory = \App\Models\Dormitory::find($asramaUuid);

        if (! $dormitory) {
            return response()->json(['success' => false, 'message' => 'Asrama tidak ditemukan.'], 404);
        }

        $genderCode = $this->dormitoryGenderCode($dormitory);

        // Kunci gender + satuan pendidikan: hanya santri yang sah boleh diubah.
        $eligible = \App\Models\Student::withoutGlobalScope('school_context')->whereIn('id', $data['student_ids'])
            ->where('school_id', $dormitory->school_id)
            ->when($genderCode, fn ($q) => $q->where('gender', $genderCode));

        $eligibleIds = (clone $eligible)->pluck('id')->all();

        if (count($eligibleIds) !== count($data['student_ids'])) {
            return response()->json([
                'success' => false,
                'message' => 'Terdapat santri di luar gender/satuan pendidikan asrama ini — status tidak diubah.',
            ], 422);
        }

        $updated = $eligible->update(['boarding_status' => $data['status']]);

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'message' => $updated.' santri ditandai '.($data['status'] === 'boarding' ? 'BOARDING (tinggal di asrama)' : 'NON-BOARDING (tidak tinggal di asrama)').'.',
        ]);
    }

    /**
     * BERHENTI MONDOK: tutup penghuni asrama, santri tetap aktif di sekolah.
     */
    public function checkoutResident(Request $request, string $userId, string $asramaUuid, string $residentId)
    {
        $data = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $resident = \App\Models\DormitoryResident::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->find($residentId);

        if (! $resident) {
            return response()->json(['success' => false, 'message' => 'Penghuni aktif tidak ditemukan.'], 404);
        }

        $resident->update([
            'is_active' => false,
            'check_out_date' => now()->toDateString(),
            'check_out_reason' => $data['reason'] ?? 'Berhenti mondok',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Santri berhenti mondok — kamar dikosongkan, status kehadiran sekolah tetap aktif.',
        ]);
    }

    /**
     * AJUKAN mutasi kamar (jejak approval di dormitory_room_moves).
     */
    public function requestMove(Request $request, string $userId, string $asramaUuid, string $residentId)
    {
        $data = $request->validate([
            'to_room_id' => 'required|exists:dormitory_rooms,id',
            'reason' => 'nullable|string|max:255',
        ]);

        $resident = \App\Models\DormitoryResident::where('dormitory_id', $asramaUuid)
            ->where('is_active', true)->find($residentId);

        if (! $resident) {
            return response()->json(['success' => false, 'message' => 'Penghuni aktif tidak ditemukan.'], 404);
        }

        $toRoom = \App\Models\DormitoryRoom::where('dormitory_id', $asramaUuid)->find($data['to_room_id']);

        if (! $toRoom) {
            return response()->json(['success' => false, 'message' => 'Kamar tujuan tidak ditemukan.'], 404);
        }

        if ((string) $toRoom->id === (string) $resident->room_id) {
            return response()->json(['success' => false, 'message' => 'Kamar tujuan sama dengan kamar saat ini.'], 422);
        }

        $terisi = \App\Models\DormitoryResident::where('room_id', $toRoom->id)->where('is_active', true)->count();

        if ($terisi >= (int) ($toRoom->capacity ?? 0)) {
            return response()->json(['success' => false, 'message' => 'Kamar tujuan penuh ('.$terisi.'/'.$toRoom->capacity.').'], 422);
        }

        $activeYearId = \App\Models\AcademicYear::where('is_active', true)->value('id');

        \App\Models\DormitoryRoomMove::forceCreate([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'student_id' => $resident->student_id,
            'from_room_id' => $resident->room_id,
            'to_room_id' => $toRoom->id,
            'dormitory_id' => $asramaUuid,
            'academic_year_id' => $activeYearId,
            'move_date' => now()->toDateString(),
            'reason' => $data['reason'] ?? null,
            'move_type' => $resident->room_id ? 'rotasi' : 'permintaan',
            'approval_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan mutasi kamar dibuat — menunggu persetujuan.',
        ]);
    }

    /**
     * Daftar mutasi kamar menunggu persetujuan.
     */
    public function pendingMoves(Request $request, string $userId, string $asramaUuid)
    {
        $moves = \App\Models\DormitoryRoomMove::with(['student:id,name', 'fromRoom:id,name,code', 'toRoom:id,name,code'])
            ->where('dormitory_id', $asramaUuid)
            ->where('approval_status', 'pending')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'student' => $m->student?->name ?? '-',
                'from_room' => $m->fromRoom?->name ?? $m->fromRoom?->code ?? '-',
                'to_room' => $m->toRoom?->name ?? $m->toRoom?->code ?? '-',
                'reason' => $m->reason,
                'tanggal' => $m->move_date,
            ]);

        return response()->json(['success' => true, 'moves' => $moves]);
    }

    /**
     * SETUJUI mutasi kamar → penghuni benar-benar dipindah (ranjang otomatis).
     */
    public function approveMove(Request $request, string $userId, string $asramaUuid, string $moveId)
    {
        $move = \App\Models\DormitoryRoomMove::where('dormitory_id', $asramaUuid)
            ->where('approval_status', 'pending')->find($moveId);

        if (! $move) {
            return response()->json(['success' => false, 'message' => 'Mutasi tidak ditemukan / sudah diproses.'], 404);
        }

        TransaksiKunci::jalankan(function () use ($move) {
            $resident = \App\Models\DormitoryResident::where('student_id', $move->student_id)
                ->where('dormitory_id', $move->dormitory_id)
                ->where('is_active', true)->first();

            if (! $resident) {
                $resident = \App\Models\DormitoryResident::create([
                    'student_id' => $move->student_id,
                    'room_id' => $move->to_room_id,
                    'dormitory_id' => $move->dormitory_id,
                    'academic_year_id' => $move->academic_year_id,
                    'bed_number' => 1,
                    'is_active' => true,
                    'check_in_date' => now()->toDateString(),
                ]);
            } else {
                $nextBed = ((int) \App\Models\DormitoryResident::where('room_id', $move->to_room_id)->max('bed_number')) + 1;

                $resident->update([
                    'room_id' => $move->to_room_id,
                    'bed_number' => $nextBed,
                ]);
            }

            $move->update([
                'approval_status' => 'approved',
                'approved_by' => auth()->id(),
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Mutasi kamar disetujui & penghuni dipindahkan.']);
    }

    /**
     * TOLAK mutasi kamar (penghuni tidak berpindah).
     */
    public function rejectMove(Request $request, string $userId, string $asramaUuid, string $moveId)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:255']);

        $move = \App\Models\DormitoryRoomMove::where('dormitory_id', $asramaUuid)
            ->where('approval_status', 'pending')->find($moveId);

        if (! $move) {
            return response()->json(['success' => false, 'message' => 'Mutasi tidak ditemukan / sudah diproses.'], 404);
        }

        $move->update([
            'approval_status' => 'rejected',
            'approved_by' => auth()->id(),
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json(['success' => true, 'message' => 'Mutasi kamar ditolak.']);
    }

    public function removeResident(Request $request, string $userId, string $asramaUuid, string $roomUuid)
    {
        $request->validate([
            'resident_id' => 'required|exists:dormitory_residents,id',
        ]);

        $resident = DormitoryResident::where('id', $request->resident_id)
            ->where('room_id', $roomUuid)
            ->where('dormitory_id', $asramaUuid)
            ->where('is_active', true)
            ->first();

        if (! $resident) {
            return response()->json(['success' => false, 'message' => 'Penghuni tidak ditemukan di kamar ini.'], 404);
        }

        $resident->update(['room_id' => null, 'bed_number' => null]);

        return response()->json([
            'success' => true,
            'message' => 'Penghuni berhasil dikeluarkan dari kamar.',
        ]);
    }
}
