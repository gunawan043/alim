<?php

namespace App\Services\Dormitory;

use App\Models\Dormitory;
use App\Models\DormitoryResident;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Models\Student;
use App\Support\StudentOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sumber isi template penempatan santri asrama.
 *
 * Template SELALU memuat seluruh santri aktif satuan pendidikan asrama —
 * termasuk yang belum berkamar — sehingga pengguna cukup melengkapi sel yang
 * masih kosong. Baris yang sudah ditempatkan terisi lengkap dengan gedung,
 * lantai, blok, km, wali kamar, dan koordinator yang berlaku saat ini.
 */
class DormitoryPlacementReader
{
    public function __construct(private readonly Dormitory $dormitory) {}

    /**
     * Santri aktif satuan pendidikan asrama, dengan penempatan (bila ada).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function students(?string $academicYearId = null): Collection
    {
        $academicYearId ??= $this->activeAcademicYearId();

        $genderCode = $this->dormitoryGenderCode();

        $query = Student::query()
            ->where('school_id', $this->dormitory->school_id)
            ->where('status', 'active')
            ->with([
                'currentClassHistory.studyGroup.gradeLevel',
                // Hanya penghuni pada TA aktif; penghuni lama dengan TA lain
                // tidak boleh mengisi kolom kamar template tahun ini.
                'dormitoryResidents' => fn ($q) => $q
                    ->where('is_active', true)
                    ->when($academicYearId, fn ($r) => $r->where('academic_year_id', $academicYearId))
                    ->with(['room.wing.assetBuilding', 'room.wing.sarprasBuilding']),
            ])
            ->select(['id', 'school_id', 'nisn', 'nis', 'name', 'gender']);

        if ($genderCode) {
            $query->where('gender', $genderCode);
        }

        return StudentOrder::apply($query)
            ->get()
            // Santri yang belum mendapat kamar diletakkan di ATAS template:
            // itulah sel yang perlu diisi pengguna, sedangkan baris terisi
            // tidak perlu disentuh. Urutan di dalam kelompok tetap urutan
            // daftar santri sekolah (sortBy stabil).
            ->sortBy(fn (Student $student) => $student->dormitoryResidents->isNotEmpty() ? 1 : 0)
            ->values()
            ->map(fn (Student $student, int $index) => $this->row($student, $index + 1))
            ->values();
    }

    /**
     * Satu baris template: data santri + penempatannya sekarang.
     *
     * @return array<string, mixed>
     */
    private function row(Student $student, int $number): array
    {
        $resident = $student->dormitoryResidents->first();
        $room = $resident?->room;
        $wing = $room?->wing;

        return [
            'no' => $number,
            'student_id' => $student->id,
            'nisn' => (string) ($student->nisn ?? ''),
            'nama' => $student->name,
            'rombel' => $student->class_name,
            'gedung' => $wing ? $this->buildingName($wing) : '',
            'lantai' => $wing?->floor ?? $room?->floor,
            'blok' => $this->blokName($wing),
            'km' => $room?->code ?? '',
            'wali_kamar' => $resident && $room ? $this->waliKamarName($room->id) : '',
            'koordinator' => $wing?->supervisor?->name ?? '',
            'room_id' => $room?->id,
            'resident_id' => $resident?->id,
        ];
    }

    /**
     * Nama gedung (bukan "nama gedung — lantai n").
     */
    public function buildingName(?DormitoryWing $wing): string
    {
        return $wing?->building_name ?? '';
    }

    /**
     * Nama blok: bagian nama gedung sebelum " — " (mis. "Zainab — Lantai 1"
     * → "Zainab"). Bila tidak ada pemisah, nama gedung dipakai apa adanya.
     */
    public function blokName(?DormitoryWing $wing): string
    {
        if (! $wing) {
            return '';
        }

        $name = (string) $wing->name;
        $parts = explode(' — ', $name);

        return trim($parts[0]) !== '' ? trim($parts[0]) : $name;
    }

    /**
     * Semua kamar asrama + info gedung/lantai/blok untuk pilihan di template.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rooms(): Collection
    {
        return DormitoryRoom::query()
            ->where('dormitory_id', $this->dormitory->id)
            ->where('is_active', true)
            ->with(['wing.assetBuilding', 'wing.sarprasBuilding'])
            ->orderBy('code')
            ->get()
            ->map(fn (DormitoryRoom $room) => [
                'room_id' => $room->id,
                'km' => $room->code,
                'gedung' => $room->wing ? $this->buildingName($room->wing) : '',
                'lantai' => $room->wing?->floor ?? $room->floor,
                'blok' => $room->wing ? $this->blokName($room->wing) : '',
                'wali_kamar' => $this->waliKamarName($room->id),
                'koordinator' => $room->wing?->supervisor?->name ?? '',
                'kapasitas' => (int) $room->capacity,
                'terisi' => (int) DormitoryResident::where('room_id', $room->id)
                    ->where('is_active', true)
                    ->count(),
            ])
            ->values();
    }

    /**
     * Nama wali kamar aktif per kamar.
     *
     * Memakai rentang tanggal, bukan `room_supervisors` seluruhnya: data
     * lama memuat penugasan yang sudah berakhir, dan penugasan terbaru per
     * kamar yang dipakai.
     */
    private function waliKamarName(string $roomId): string
    {
        $name = DB::table('room_supervisors as rs')
            ->join('users as u', 'u.id', '=', 'rs.user_id')
            ->where('rs.room_id', $roomId)
            ->where('rs.status', 'active')
            ->whereNull('rs.deleted_at')
            ->whereDate('rs.start_date', '<=', today())
            ->where(fn ($q) => $q->whereNull('rs.end_date')->orWhereDate('rs.end_date', '>=', today()))
            ->orderByDesc('rs.start_date')
            ->orderByDesc('rs.created_at')
            ->value('u.name');

        return (string) ($name ?? '');
    }

    /**
     * DAFTAR GEDUNG LENGKAP dari master Sarpras pada satuan kerja asrama.
     *
     * Sengaja tidak hanya gedung yang sudah punya kamar: pengguna butuh
     * referensi seluruh gedung yang terdaftar agar isiannya bisa dicocokkan
     * sistem. Gedung tanpa kamar tetap tampil dengan penanda "belum ada kamar".
     *
     * @return Collection<int, array{building_code: string, gedung: string, jenis: string, lantai: int|null, total_kamar_gedung: int, kamar: int, kapasitas: int, terisi: int, sisa_ranjang: int, kamar_kosong: int, wali_kamar: string, tercatat: bool}>
     */
    public function buildings(): Collection
    {
        $workUnitId = $this->dormitory->work_unit_id;

        $master = \App\Models\AssetBuilding::query()
            ->when($workUnitId, fn ($q) => $q->where('work_unit_id', $workUnitId))
            ->where('is_active', true)
            ->orderBy('building_code')
            ->get(['id', 'building_code', 'building_name', 'building_type', 'total_floors', 'total_rooms']);

        // Ringkasan per gedung dari kamar asrama yang benar-benar terdaftar.
        $byBuilding = $this->rooms()
            ->groupBy(fn (array $room) => mb_strtolower($room['gedung']))
            ->map(function ($group) {
                $kapasitas = (int) $group->sum('kapasitas');
                $terisi = (int) $group->sum('terisi');

                return [
                    'kamar' => $group->count(),
                    'kapasitas' => $kapasitas,
                    'terisi' => $terisi,
                    'sisa_ranjang' => max(0, $kapasitas - $terisi),
                    'kamar_kosong' => $group->filter(fn ($r) => $r['kapasitas'] > $r['terisi'])->count(),
                    'wali_kamar' => $group
                        ->filter(fn ($r) => $r['wali_kamar'] !== '')
                        ->map(fn ($r) => $r['wali_kamar'].' ('.$r['km'].')')
                        ->unique()
                        ->implode(', '),
                ];
            });

        $rows = $master->map(function ($building) use ($byBuilding) {
            $ringkas = $byBuilding->get(mb_strtolower((string) $building->building_name));

            return [
                'building_code' => (string) $building->building_code,
                'gedung' => (string) $building->building_name,
                'jenis' => (string) ($building->building_type ?? ''),
                'lantai' => $building->total_floors ? (int) $building->total_floors : null,
                'total_kamar_gedung' => (int) ($building->total_rooms ?? 0),
                'kamar' => $ringkas['kamar'] ?? 0,
                'kapasitas' => $ringkas['kapasitas'] ?? 0,
                'terisi' => $ringkas['terisi'] ?? 0,
                'sisa_ranjang' => $ringkas['sisa_ranjang'] ?? 0,
                'kamar_kosong' => $ringkas['kamar_kosong'] ?? 0,
                'wali_kamar' => $ringkas['wali_kamar'] ?? '',
                'tercatat' => $ringkas !== null,
            ];
        })->values();

        // Gedung yang dipakai kamar tetapi tidak ada di master satuan kerja
        // ini tetap ditampilkan supaya tidak ada kamar yang "hilang" dari
        // referensi (bisa jadi gedungnya tercatat di satuan kerja lain).
        $known = $master->map(fn ($b) => mb_strtolower((string) $b->building_name))->all();

        foreach ($byBuilding as $nama => $ringkas) {
            if (in_array($nama, $known, true)) {
                continue;
            }

            // Nama diambil dari kamar aslinya (bukan kunci huruf kecil).
            $namaAsli = $this->rooms()
                ->first(fn ($r) => mb_strtolower($r['gedung']) === $nama)['gedung'] ?? $nama;

            $rows->push(array_merge($ringkas, [
                'building_code' => '',
                'gedung' => $namaAsli,
                'jenis' => 'asrama',
                'lantai' => null,
                'total_kamar_gedung' => 0,
                'tercatat' => false,
            ]));
        }

        return $rows->values();
    }

    /**
     * DAFTAR STAF ASRAMA LENGKAP: seluruh GTK yang terdata pada satuan kerja
     * asrama ini (jabatan struktural + tugas tambahan) DAN wali kamar yang
     * sudah ditugaskan — bukan hanya yang kebetulan sudah memegang kamar.
     *
     * Hanya data dari sistem ini yang bisa dibaca saat import, jadi daftar
     * ini adalah satu-satunya sumber nama yang sah.
     *
     * @return array<int, array{nama: string, peran: string, kamar: string, sumber: string}>
     */
    public function staff(): array
    {
        $workUnitId = $this->dormitory->work_unit_id;
        $asrama = (string) $this->dormitory->name;

        $rows = [];

        // 1) GTK yang terdata di satuan kerja asrama ini.
        if ($workUnitId) {
            $gtk = DB::table('gtk_work_unit as g')
                ->join('users as u', 'u.id', '=', 'g.user_id')
                ->leftJoin('structural_positions as sp', 'sp.id', '=', 'g.position_id')
                ->where('g.work_unit_id', $workUnitId)
                ->whereNull('u.deleted_at')
                ->get(['u.name as nama', 'sp.name as jabatan', 'g.jabatan as jabatan_lama']);

            foreach ($gtk as $person) {
                $peran = $person->jabatan ?: ucwords(str_replace('_', ' ', (string) $person->jabatan_lama)) ?: 'Staf Asrama';

                $rows[$person->nama] = [
                    'nama' => (string) $person->nama,
                    'peran' => (string) $peran,
                    'kamar' => '—',
                    'sumber' => 'Data GTK satuan kerja',
                ];
            }
        }

        // 2) Wali kamar aktif per kamar — lengkapi kamar/lingkupnya.
        $wali = DB::table('room_supervisors as rs')
            ->join('users as u', 'u.id', '=', 'rs.user_id')
            ->join('dormitory_rooms as r', 'r.id', '=', 'rs.room_id')
            ->where('rs.dormitory_id', $this->dormitory->id)
            ->where('rs.status', 'active')
            ->whereNull('rs.deleted_at')
            ->whereDate('rs.start_date', '<=', today())
            ->where(fn ($q) => $q->whereNull('rs.end_date')->orWhereDate('rs.end_date', '>=', today()))
            ->orderBy('r.code')
            ->get(['u.name as nama', 'r.code as kamar'])
            ->groupBy('nama');

        foreach ($wali as $nama => $group) {
            $kamar = $group->pluck('kamar')->unique()->implode(', ');

            if (isset($rows[(string) $nama])) {
                $rows[(string) $nama]['kamar'] = $kamar;
                $rows[(string) $nama]['sumber'] = 'GTK + wali kamar';

                continue;
            }

            $rows[(string) $nama] = [
                'nama' => (string) $nama,
                'peran' => 'Wali Kamar',
                'kamar' => $kamar,
                'sumber' => 'Penugasan wali kamar',
            ];
        }

        if ($rows === []) {
            return [[
                'nama' => '— belum ada data —',
                'peran' => 'Belum ada GTK/staf asrama terdata pada satuan kerja '.$asrama,
                'kamar' => '—',
                'sumber' => '—',
            ]];
        }

        return collect($rows)
            ->sortBy(fn (array $row) => mb_strtolower($row['nama']))
            ->values()
            ->all();
    }

    /**
     * Nama pengasuh gedung/blok yang sudah tercatat (untuk koordinator).
     *
     * @return array<int, string>
     */
    public function coordinators(): array
    {
        return $this->rooms()
            ->pluck('koordinator')
            ->filter(fn ($name) => $name !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function activeAcademicYearId(): ?string
    {
        return \App\Models\AcademicYear::where('is_active', true)->value('id');
    }

    /**
     * Kode gender santri (L/P) yang boleh menghuni asrama ini.
     */
    public function dormitoryGenderCode(): ?string
    {
        return match ($this->dormitory->gender) {
            'putra' => 'L',
            'putri' => 'P',
            default => null,
        };
    }
}
