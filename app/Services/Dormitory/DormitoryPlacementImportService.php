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

    /**
     * Rencana kamar baru dari sheet PILIHAN_KAMAR: kunci nama kamar → baris
     * rencana (nama, gedung, lantai, blok, kapasitas, tipe). Diisi oleh
     * controller dari berkas yang diunggah; kosong berarti tidak ada kamar
     * baru yang boleh dibuat.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $roomPlans = [];

    public function __construct(private readonly Dormitory $dormitory)
    {
        $this->reader = new DormitoryPlacementReader($dormitory);
    }

    /**
     * @param  array<int, array<string, mixed>>  $plans
     */
    public function withRoomPlans(array $plans): self
    {
        $this->roomPlans = [];

        foreach ($plans as $plan) {
            $name = trim((string) ($plan['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $this->roomPlans[$this->roomKey($name)] = $plan;
        }

        return $this;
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
        $roomsByName = $this->roomsByName($roomsByCode);
        $plannedRooms = $this->plannedRoomsByKey();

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

                [$status, $message, $roomId] = $this->planStudent($student, $row['km'], $roomsByCode, $roomsByName, $occupiedByRoom, $plannedRooms);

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
        $roomsByName = $this->roomsByName($roomsByCode);
        $plannedRooms = $this->plannedRoomsByKey();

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
                    fn () => $this->applyItem($item, $roomsByCode, $roomsByName, $plannedRooms, $academicYearId)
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
     * @param  Collection<string, DormitoryRoom>  $roomsByCode  kode kamar (huruf besar) → kamar
     * @param  Collection<string, DormitoryRoom>  $roomsByName  nama kamar (huruf kecil) → kamar
     * @param  array<string, DormitoryRoom>  $plannedRooms  kamar baru yang direncanakan: kunci nama → kamar
     * @return array{0: string, 1: string, 2: ?string} status, keterangan, room_id
     */
    private function planStudent(Student $student, string $km, Collection $roomsByCode, Collection $roomsByName, array $occupiedByRoom, array &$plannedRooms): array
    {
        $active = $this->activeResident($student->id);

        // KM dikosongkan: santri tidak mondok di asrama ini.
        if ($km === '') {
            return $active
                ? ['unchecked', 'Akan dikeluarkan dari kamar '.($active->room?->code ?? '-').' (kolom KM dikosongkan).', $active->room_id]
                : ['empty', 'Belum ditempatkan — biarkan kosong bila tidak mondok.', null];
        }

        $room = $this->findRoom($km, $roomsByCode, $roomsByName);
        $roomBaru = false;

        if (! $room) {
            $room = $this->plannedRoom($km, $plannedRooms);
            if (! $room) {
                return ['invalid', "Kode kamar '{$km}' tidak ada di asrama ini.", null];
            }
            $roomBaru = true;
        }

        if (! $roomBaru && $active && (string) $active->room_id === (string) $room->id) {
            return ['unchanged', 'Sudah di kamar '.($room->name ?: $room->code).'.', $room->id];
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

        $label = $room->name ?: $room->code;
        $note = $roomBaru ? ' (kamar baru '.$room->code.')' : '';

        return $active
            ? ['moved', 'Pindah dari '.($active->room?->code ?? '-').' ke '.$label.$note.'.', $room->id]
            : ['placed', 'Ditempatkan ke '.$label.$note.'.', $room->id];
    }

    /**
     * Satu baris rencana. Mengembalikan ringkasan langkah yang terjadi, atau
     * null bila ternyata sudah sesuai dengan data sekarang.
     *
     * @return array{type: string, rooms: array<string, int>}|null
     */
    private function applyItem(array $item, Collection $roomsByCode, Collection $roomsByName, array &$plannedRooms, string $academicYearId): ?array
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

        $room = $this->findRoom((string) $item['km'], $roomsByCode, $roomsByName);
        if (! $room) {
            $room = $this->plannedRoom((string) $item['km'], $plannedRooms);
            if (! $room) {
                throw new \RuntimeException("Kode kamar '{$item['km']}' tidak ada di asrama ini.");
            }
            // Kamar baru belum tersimpan: buat sekarang, lalu daftarkan agar
            // baris berikutnya dengan nama kamar yang sama memakai kamar ini.
            $room = $this->persistPlannedRoom($room);
            $plannedRooms[$this->roomKey((string) $item['km'])] = $room;
            $roomsByCode->put(mb_strtoupper(trim((string) $room->code)), $room);
            $roomsByName->put($this->roomKey((string) $room->name), $room);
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
     * Cari kamar dari isian kolom KM: cocokkan kode (huruf besar) lebih dulu,
     * lalu nama kamar (huruf kecil, spasi dirapikan). Kolom KM di template
     * berisi nama kamar (mis. "28") atau kode kamar.
     *
     * @param  Collection<string, DormitoryRoom>  $roomsByCode
     * @param  Collection<string, DormitoryRoom>  $roomsByName
     */
    private function findRoom(string $km, Collection $roomsByCode, Collection $roomsByName): ?DormitoryRoom
    {
        $value = trim($km);

        return $roomsByCode->get(mb_strtoupper($value))
            ?? $roomsByName->get($this->roomKey($value));
    }

    /**
     * Kunci nama kamar: huruf kecil, spasi berulang dirapikan.
     */
    private function roomKey(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    /**
     * @param  Collection<string, DormitoryRoom>  $roomsByCode
     * @return Collection<string, DormitoryRoom> nama kamar (huruf kecil) → kamar
     */
    private function roomsByName(Collection $roomsByCode): Collection
    {
        return $roomsByCode
            ->filter(fn (DormitoryRoom $room) => trim((string) $room->name) !== '')
            ->keyBy(fn (DormitoryRoom $room) => $this->roomKey((string) $room->name));
    }

    /**
     * Kamar yang belum terdaftar (nama kamar baru, mis. "28") direncanakan
     * dari sheet PILIHAN_KAMAR: baris dengan kolom KAMAR = nama tersebut
     * menentukan gedung, lantai, blok, kapasitas, dan tipe kamar. Tanpa baris
     * itu di sheet PILIHAN_KAMAR, isian tidak dikenali.
     *
     * @param  array<string, DormitoryRoom>  $plannedRooms
     */
    private function plannedRoom(string $km, array &$plannedRooms): ?DormitoryRoom
    {
        $key = $this->roomKey($km);
        if (isset($plannedRooms[$key])) {
            return $plannedRooms[$key];
        }

        $plan = $this->roomPlan($km);
        if (! $plan) {
            return null;
        }

        $room = new DormitoryRoom;
        $room->id = (string) Str::uuid();
        $room->dormitory_id = $this->dormitory->id;
        $room->wing_id = '';
        $room->code = $this->roomCodeForPlan($plan);
        $room->name = $plan['name'];
        $room->floor = $plan['floor'];
        $room->gender = $plan['gender'];
        $room->capacity = $plan['capacity'];
        $room->room_type = $plan['room_type'];
        $room->is_active = true;

        return $plannedRooms[$key] = $room;
    }

    /**
     * Rencana kamar dari sheet PILIHAN_KAMAR (nama kamar → rencana), hanya
     * bila kamar itu belum ada di asrama ini. Gedung, lantai, dan kapasitas
     * dari sheet dicocokkan ke master Sarpras (gedung asrama) dan blok yang
     * sudah ada; tanpa gedung yang dikenali, kamar tidak bisa dibuat.
     *
     * @return array<string, mixed>|null
     */
    private function roomPlan(string $name): ?array
    {
        $plan = $this->roomPlans[$this->roomKey($name)] ?? null;

        if (! $plan) {
            return null;
        }

        // Nama kamar sudah dipakai kamar lain di asrama ini → bukan kamar baru.
        if (DormitoryRoom::where('dormitory_id', $this->dormitory->id)
            ->whereRaw('LOWER(TRIM(name)) = ?', [$this->roomKey((string) ($plan['nama'] ?? ''))])
            ->exists()) {
            return null;
        }

        $building = $this->buildingForPlan($plan);
        if (! $building) {
            return null;
        }

        $floor = max(1, (int) ($plan['lantai'] ?? 1));

        return array_merge($plan, [
            'name' => trim((string) ($plan['nama'] ?? '')),
            'asset_building_id' => $building->id,
            'building_code' => $building->building_code,
            'building_name' => $building->building_name,
            'floor' => $floor,
            'gender' => in_array($this->dormitory->gender, ['putra', 'putri'], true) ? $this->dormitory->gender : 'putra',
            // Kapasitas kosong/0 di PILIHAN_KAMAR → default 24, sama seperti kamar bawaan asrama.
            'capacity' => (int) ($plan['kapasitas'] ?? 0) > 0 ? (int) $plan['kapasitas'] : 24,
            'room_type' => $this->roomTypeForPlan((string) ($plan['tipe'] ?? '')),
            'code' => (string) ($plan['kode'] ?? ''),
        ]);
    }

    /**
     * Gedung Sarpras untuk rencana kamar: cocokkan kode gedung, nama gedung,
     * atau nama blok dari sheet PILIHAN_KAMAR ke gedung asrama satuan kerja
     * asrama ini.
     *
     * @param  array<string, mixed>  $plan
     */
    private function buildingForPlan(array $plan): ?\App\Models\AssetBuilding
    {
        $query = \App\Models\AssetBuilding::query()
            ->where('is_active', true)
            ->where('building_type', 'asrama')
            ->when($this->dormitory->work_unit_id, fn ($q) => $q->where('work_unit_id', $this->dormitory->work_unit_id))
            ->where(fn ($q) => $q->whereNull('school_id')->orWhere('school_id', $this->dormitory->school_id));

        $kode = trim((string) ($plan['kode'] ?? ''));
        if ($kode !== '') {
            $building = (clone $query)->whereRaw('UPPER(building_code) = ?', [mb_strtoupper($kode)])->first();
            if ($building) {
                return $building;
            }
        }

        $nama = trim((string) ($plan['gedung'] ?? ''));
        $blok = trim((string) ($plan['blok'] ?? ''));

        foreach ([$nama, $blok] as $candidate) {
            if ($candidate === '') {
                continue;
            }

            $building = (clone $query)->whereRaw('LOWER(building_name) = ?', [$this->roomKey($candidate)])->first();

            if ($building) {
                return $building;
            }
        }

        return null;
    }

    /**
     * Tipe kamar dari sheet PILIHAN_KAMAR dipetakan ke enum database.
     */
    private function roomTypeForPlan(string $tipe): string
    {
        $tipe = mb_strtolower(trim($tipe));

        if (in_array($tipe, ['reguler', 'khusus', 'isolasi', 'musyrif'], true)) {
            return $tipe;
        }

        if (str_contains($tipe, 'isolasi')) {
            return 'isolasi';
        }

        if (str_contains($tipe, 'musyrif') || str_contains($tipe, 'staf')) {
            return 'musyrif';
        }

        if (str_contains($tipe, 'tahfidz') || str_contains($tipe, 'tahfiz') || str_contains($tipe, 'khusus')) {
            return 'khusus';
        }

        return 'reguler';
    }

    /**
     * Simpan kamar yang baru direncanakan: buat blok (bila belum ada) dari
     * gedung + lantai PILIHAN_KAMAR, lalu simpan kamarnya.
     */
    private function persistPlannedRoom(DormitoryRoom $room): DormitoryRoom
    {
        $plan = $this->roomPlan((string) $room->name);
        if (! $plan) {
            throw new \RuntimeException("Data kamar '{$room->name}' tidak ditemukan di sheet PILIHAN_KAMAR.");
        }

        $room->wing_id = $this->ensureWing($plan);
        $room->code = $this->roomCodeForPlan($plan);
        $room->save();

        return $room->fresh();
    }

    /**
     * Blok/lantai untuk kamar baru: pakai blok asrama yang sudah ada untuk
     * gedung + lantai tersebut, atau buat dari gedung Sarpras bila belum ada.
     *
     * @param  array<string, mixed>  $plan
     */
    private function ensureWing(array $plan): string
    {
        $wing = \App\Models\DormitoryWing::query()
            ->where('dormitory_id', $this->dormitory->id)
            ->where('asset_building_id', $plan['asset_building_id'])
            ->where('floor', $plan['floor'])
            ->first();

        if (! $wing) {
            $wing = \App\Models\DormitoryWing::create([
                'dormitory_id' => $this->dormitory->id,
                'asset_building_id' => $plan['asset_building_id'],
                'code' => $this->uniqueWingCode($plan['building_code'], (int) $plan['floor']),
                'name' => $plan['building_name'].' — Lantai '.$plan['floor'],
                'floor' => $plan['floor'],
                'gender' => in_array($this->dormitory->gender, ['putra', 'putri'], true) ? $this->dormitory->gender : 'putra',
                'capacity' => 0,
                'total_rooms' => 0,
                'is_active' => true,
                'notes' => 'Dibuat dari import penempatan',
            ]);
        }

        return (string) $wing->id;
    }

    private function uniqueWingCode(string $base, int $floor): string
    {
        $base = Str::upper(Str::limit(trim($base), 18, '')) ?: 'GEDUNG';
        $code = $floor > 1 ? Str::upper(Str::limit($base, 15, '')).'-L'.$floor : $base;

        if ($floor > 1 && \App\Models\DormitoryWing::where('dormitory_id', $this->dormitory->id)->where('code', $code)->exists()) {
            $code = $base;
        }

        $counter = 2;
        while (\App\Models\DormitoryWing::where('dormitory_id', $this->dormitory->id)->where('code', $code)->exists()) {
            $code = Str::upper(Str::limit($base, 15, '')).'-'.$counter++;
        }

        return $code;
    }

    /**
     * Kode kamar untuk kamar baru dari rencana PILIHAN_KAMAR:
     * - nama kamar berupa angka (mis. "30") → KM-PA-0030 / KM-PI-0030
     *   (merujuk nomor kamar); bila sudah terpakai, lanjut nomor berikutnya.
     * - nama bukan angka → KM-PA/PI-XXXX berurutan.
     * - kode eksplisit dari sheet (kolom kode_kamar) dipakai bila tersedia.
     *
     * @param  array<string, mixed>  $plan
     */
    private function roomCodeForPlan(array $plan): string
    {
        $preferred = trim((string) ($plan['code'] ?? ''));
        if ($preferred !== '' && ! DormitoryRoom::where('code', $preferred)->exists()) {
            return $preferred;
        }

        $name = trim((string) ($plan['name'] ?? ''));
        if ($name !== '' && ctype_digit($name)) {
            $code = $this->roomPrefix().str_pad((string) (int) $name, 4, '0', STR_PAD_LEFT);
            if (! DormitoryRoom::where('code', $code)->exists()) {
                return $code;
            }
        }

        return $this->nextRoomCode(null);
    }

    private function roomPrefix(): string
    {
        return 'KM-'.($this->dormitory->gender === 'putri' ? 'PI' : 'PA').'-';
    }

    /**
     * Kode kamar unik (kolom code unik global): kode dari PILIHAN_KAMAR bila
     * belum terpakai, atau KM-PA/PI-XXXX berikutnya.
     */
    private function nextRoomCode(?string $preferred): string
    {
        $preferred = trim((string) $preferred);

        if ($preferred !== '' && ! DormitoryRoom::where('code', $preferred)->exists()) {
            return $preferred;
        }

        $prefix = $this->roomPrefix();
        $last = DormitoryRoom::query()
            ->where('dormitory_id', $this->dormitory->id)
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        $number = $last && preg_match('/(\d+)$/', $last, $match) ? (int) $match[1] : 0;

        do {
            $number++;
            $code = $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
        } while (DormitoryRoom::where('code', $code)->exists());

        return $code;
    }

    /**
     * Kamar yang direncanakan dibuat (nama → kamar sementara) untuk preview.
     *
     * @return array<string, DormitoryRoom>
     */
    private function plannedRoomsByKey(): array
    {
        return [];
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
