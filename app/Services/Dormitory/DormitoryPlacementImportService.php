<?php

namespace App\Services\Dormitory;

use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryRoomMove;
use App\Models\Student;
use App\Support\TransaksiKunci;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Import penempatan santri dari template asrama.
 *
 * Dua langkah, seperti impor massal lain di aplikasi ini:
 *  1. `preview()` hanya membaca dan mengembalikan rencana per santri
 *     (baris kosong / tanpa perubahan / ditempatkan / dipindah / dikeluarkan /
 *     ditolak). Tidak ada data yang ditulis.
 *  2. `apply()` menjalankan rencana yang sudah diperiksa dan mengembalikan
 *     santri yang DITOLAK agar pengguna tahu mana yang belum tersimpan.
 *
 * Sumber kebenaran penempatan tetap `dormitory_residents`; riwayat pindah
 * kamar ditulis ke `dormitory_room_moves`, sama seperti alur pindah kamar.
 */
class DormitoryPlacementImportService
{
    private readonly DormitoryPlacementReader $reader;

    public function __construct(private readonly Dormitory $dormitory)
    {
        $this->reader = new DormitoryPlacementReader($dormitory);
    }

    /**
     * Bandingkan berkas dengan data sekarang.
     *
     * @param  array<int, array{row: int, nisn: string, nama: string, km: string}>  $rows
     * @return array{items: array<int, array<string, mixed>>, summary: array<string, int>, academic_year_id: ?string}
     */
    public function preview(array $rows): array
    {
        $academicYearId = $this->reader->activeAcademicYearId();

        $students = Student::query()
            ->where('school_id', $this->dormitory->school_id)
            ->get(['id', 'school_id', 'nisn', 'name', 'gender'])
            ->keyBy(fn (Student $s) => trim((string) $s->nisn));

        $occupiedByRoom = $this->occupancyByRoom();
        $roomsByCode = $this->roomsByCode();

        $seenStudents = [];
        $items = [];

        foreach ($rows as $row) {
            $status = 'invalid';
            $message = '';

            if ($row['nisn'] === '') {
                $message = 'NISN kosong.';
            } elseif (! $students->has($row['nisn'])) {
                $message = 'NISN tidak ditemukan di satuan pendidikan asrama ini.';
            } elseif (isset($seenStudents[$row['nisn']])) {
                $message = "NISN ganda — baris {$seenStudents[$row['nisn']]} sudah memakai NISN ini.";
            } else {
                $student = $students->get($row['nisn']);
                $seenStudents[$row['nisn']] = $row['row'];

                [$status, $message, $roomId] = $this->planStudent($student, $row['km'], $roomsByCode, $occupiedByRoom);

                // Baris berikutnya dalam berkas yang sama tidak boleh mengisi
                // ranjang yang sudah dipesan baris sebelumnya.
                if ($roomId !== null && in_array($status, ['placed', 'moved'], true)) {
                    $occupiedByRoom[$roomId] = ($occupiedByRoom[$roomId] ?? 0) + 1;
                }
            }

            $items[] = array_merge($row, [
                'student_id' => $students->has($row['nisn']) ? $students->get($row['nisn'])->id : null,
                'status' => $status,
                'message' => $message,
            ]);
        }

        return [
            'items' => $items,
            'summary' => $this->summarize($items),
            'academic_year_id' => $academicYearId,
        ];
    }

    /**
     * Jalankan rencana (dari preview) dalam satu transaksi.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{placed: int, moved: int, unchecked: int, failed: array<int, string>, rooms: array<string, int>, nothing?: bool}
     */
    public function apply(array $items): array
    {
        $result = [
            'placed' => 0,
            'moved' => 0,
            'unchecked' => 0,
            'failed' => [],
            'rooms' => [],
        ];

        $academicYearId = $this->reader->activeAcademicYearId();
        if (! $academicYearId) {
            $result['failed'][] = 'Tidak ada tahun ajaran aktif — penempatan tidak disimpan.';

            return $result;
        }

        $roomsByCode = $this->roomsByCode();

        // Penghitung dan daftar kegagalan dikumpulkan di array indeks; array
        // PHP memakai nilai saat dipakai sebagai parameter closure, sehingga
        // hasil applyItem harus diambil dari return-nya.
        $tally = ['placed' => 0, 'moved' => 0, 'unchecked' => 0, 'rooms' => [], 'failed' => []];
        $applied = 0;

        foreach ($items as $item) {
            if (in_array($item['status'], ['unchanged', 'invalid', 'empty'], true)) {
                continue;
            }

            try {
                $step = TransaksiKunci::jalankan(
                    fn () => $this->applyItem($item, $roomsByCode, $academicYearId)
                );

                if ($step === null) {
                    continue;
                }

                $tally[$step['type']]++;
                foreach ($step['rooms'] as $code => $total) {
                    $tally['rooms'][$code] = ($tally['rooms'][$code] ?? 0) + $total;
                }
                $applied++;
            } catch (\Throwable $e) {
                $tally['failed'][] = "Baris {$item['row']} ({$item['nama']}): ".$e->getMessage();
            }
        }

        $result['placed'] = $tally['placed'];
        $result['moved'] = $tally['moved'];
        $result['unchecked'] = $tally['unchecked'];
        $result['rooms'] = $tally['rooms'];
        $result['failed'] = $tally['failed'];

        // Rencana bisa basi: pengguna menekan "terapkan" dua kali atau berkas
        // yang sama diunggah ulang. Bila tak ada satu pun yang berubah, cukup
        // laporkan bahwa penempatan sudah sesuai.
        if ($applied === 0 && $result['failed'] === []) {
            $result['nothing'] = true;
        }

        return $result;
    }

    /**
     * Tentukan tindakan untuk satu santri.
     *
     * @return array{0: string, 1: string, 2: ?string} status, keterangan, room_id
     */
    private function planStudent(Student $student, string $km, Collection $roomsByCode, array $occupiedByRoom): array
    {
        $active = $this->activeResident($student->id);

        // KM dikosongkan: santri tidak mondok di asrama ini.
        if ($km === '') {
            return $active
                ? ['unchecked', 'Akan dikeluarkan dari kamar '.($active->room?->code ?? '-').' (kolom KM dikosongkan).', $active->room_id]
                : ['empty', 'Belum ditempatkan — biarkan kosong bila tidak mondok.', null];
        }

        $room = $roomsByCode->get(mb_strtoupper(trim($km)));
        if (! $room) {
            return ['invalid', "Kode kamar '{$km}' tidak ada di asrama ini.", null];
        }

        if ($active && (string) $active->room_id === (string) $room->id) {
            return ['unchanged', 'Sudah di kamar '.$room->code.'.', $room->id];
        }

        $genderCode = $this->reader->dormitoryGenderCode();
        if ($genderCode && $student->gender !== $genderCode) {
            return ['invalid', 'Gender santri tidak sesuai dengan asrama ini.', null];
        }

        $otherDormitory = DormitoryResident::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->when($active, fn ($q) => $q->where('id', '!=', $active->id))
            ->exists();

        if ($otherDormitory) {
            return ['invalid', 'Santri sudah tercatat sebagai penghuni aktif di asrama lain.', null];
        }

        // Ada kamar lama di asrama ini → baris lama akan dinonaktifkan,
        // sehingga kuota kamarnya harus dihitung tanpa santri tersebut.
        $terisi = (int) ($occupiedByRoom[$room->id] ?? 0)
            - (($active && (string) $active->room_id === (string) $room->id) ? 1 : 0);

        if ($terisi >= (int) $room->capacity) {
            return ['invalid', "Kamar {$room->code} penuh ({$terisi}/{$room->capacity}).", null];
        }

        return $active
            ? ['moved', 'Pindah dari '.($active->room?->code ?? '-').' ke '.$room->code.'.', $room->id]
            : ['placed', 'Ditempatkan ke '.$room->code.'.', $room->id];
    }

    /**
     * Satu baris rencana. Mengembalikan ringkasan langkah yang terjadi, atau
     * null bila ternyata sudah sesuai dengan data sekarang.
     *
     * @return array{type: string, rooms: array<string, int>}|null
     */
    private function applyItem(array $item, Collection $roomsByCode, string $academicYearId): ?array
    {
        $student = Student::find($item['student_id']);
        if (! $student) {
            throw new \RuntimeException('Santri tidak ditemukan.');
        }

        $active = $this->activeResident($student->id);

        if ($item['status'] === 'unchecked') {
            if (! $active) {
                return null;
            }

            $active->update([
                'is_active' => false,
                'check_out_date' => today()->toDateString(),
                'check_out_reason' => 'keluar',
            ]);

            return ['type' => 'unchecked', 'rooms' => []];
        }

        $room = $roomsByCode->get(mb_strtoupper(trim((string) $item['km'])));
        if (! $room) {
            throw new \RuntimeException("Kode kamar '{$item['km']}' tidak ada di asrama ini.");
        }

        if ($active && (string) $active->room_id === (string) $room->id) {
            return null;
        }

        if ((int) $room->capacity > 0
            && DormitoryResident::where('room_id', $room->id)->where('is_active', true)->count() >= (int) $room->capacity) {
            throw new \RuntimeException("Kamar {$room->code} penuh.");
        }

        $type = 'placed';

        if ($active) {
            $type = 'moved';
            $oldRoomId = $active->room_id;

            $active->update([
                'is_active' => false,
                'check_out_date' => today()->toDateString(),
                'check_out_reason' => 'pindah_kamar',
            ]);

            if ($oldRoomId) {
                DormitoryRoomMove::create([
                    'student_id' => $student->id,
                    'from_room_id' => $oldRoomId,
                    'to_room_id' => $room->id,
                    'dormitory_id' => $this->dormitory->id,
                    'academic_year_id' => $academicYearId,
                    'move_date' => today()->toDateString(),
                    'reason' => 'Import penempatan santri',
                    'move_type' => 'rotasi',
                    'approval_status' => 'approved',
                    'approved_by' => auth()->id(),
                ]);
            }
        }

        DormitoryResident::create([
            'id' => (string) Str::uuid(),
            'student_id' => $student->id,
            'room_id' => $room->id,
            'dormitory_id' => $this->dormitory->id,
            'academic_year_id' => $academicYearId,
            'bed_number' => ((int) DormitoryResident::where('room_id', $room->id)->where('is_active', true)->max('bed_number')) + 1,
            'is_active' => true,
            'check_in_date' => today()->toDateString(),
        ]);

        return ['type' => $type, 'rooms' => [$room->code => 1]];
    }

    /**
     * Penghuni aktif santri ini di asrama ini; null bila belum berkamar.
     */
    private function activeResident(string $studentId): ?DormitoryResident
    {
        return DormitoryResident::with('room:id,code')
            ->where('student_id', $studentId)
            ->where('dormitory_id', $this->dormitory->id)
            ->where('is_active', true)
            ->first();
    }

    /**
     * @return Collection<string, DormitoryRoom> kode kamar (huruf besar) → kamar
     */
    private function roomsByCode(): Collection
    {
        return DormitoryRoom::query()
            ->where('dormitory_id', $this->dormitory->id)
            ->where('is_active', true)
            ->get()
            ->keyBy(fn (DormitoryRoom $room) => mb_strtoupper(trim((string) $room->code)));
    }

    /**
     * @return array<string, int> room_id → jumlah penghuni aktif
     */
    private function occupancyByRoom(): array
    {
        return DormitoryResident::query()
            ->where('dormitory_id', $this->dormitory->id)
            ->where('is_active', true)
            ->selectRaw('room_id, COUNT(*) as total')
            ->groupBy('room_id')
            ->pluck('total', 'room_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, int>
     */
    private function summarize(array $items): array
    {
        $summary = ['placed' => 0, 'moved' => 0, 'unchecked' => 0, 'unchanged' => 0, 'invalid' => 0, 'empty' => 0];

        foreach ($items as $item) {
            $summary[$item['status']] = ($summary[$item['status']] ?? 0) + 1;
        }

        return $summary;
    }
}
