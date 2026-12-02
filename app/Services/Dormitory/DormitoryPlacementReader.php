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
     * Ringkasan gedung/lantai/blok beserta kamar dan wali kamarnya.
     *
     * Dipakai lembar "GEDUNG & STAF": pengguna perlu melihat dulu susunan
     * gedung sebelum memilih kamar, tanpa menghitung ulang dari daftar kamar.
     *
     * @return Collection<int, array{gedung: string, lantai: int|null, blok: string, kamar: int, kapasitas: int, terisi: int, kamar_kosong: int, terisi_ruang: int, wali_kamar: string, koordinator: string}>
     */
    public function buildings(): Collection
    {
        $groups = [];

        foreach ($this->rooms() as $room) {
            $key = $room['gedung'].'|'.$room['lantai'].'|'.$room['blok'];

            $groups[$key] ??= [
                'gedung' => $room['gedung'],
                'lantai' => $room['lantai'],
                'blok' => $room['blok'],
                'kamar' => 0,
                'kapasitas' => 0,
                'terisi' => 0,
                'kamar_kosong' => 0,
                'terisi_ruang' => 0,
                'wali_kamar' => [],
                'koordinator' => $room['koordinator'],
            ];

            $groups[$key]['kamar']++;
            $groups[$key]['kapasitas'] += $room['kapasitas'];
            $groups[$key]['terisi'] += $room['terisi'];

            $sisa = max(0, $room['kapasitas'] - $room['terisi']);
            if ($sisa > 0) {
                $groups[$key]['kamar_kosong']++;
                $groups[$key]['terisi_ruang'] += $sisa;
            }

            if ($room['wali_kamar'] !== '') {
                $groups[$key]['wali_kamar'][] = $room['wali_kamar'].' ('.$room['km'].')';
            }
        }

        return collect($groups)
            ->sortBy(fn (array $g) => mb_strtolower($g['gedung'].'|'.str_pad((string) $g['lantai'], 3, '0', STR_PAD_LEFT).'|'.$g['blok']))
            ->map(fn (array $g) => array_merge($g, [
                'wali_kamar' => implode(', ', array_unique($g['wali_kamar'])),
            ]))
            ->values();
    }

    /**
     * Staf asrama: wali kamar aktif per kamar + penugasan jabatan asrama.
     *
     * Satu sumber untuk dropdown "WALI KAMAR" di template, supaya nama yang
     * dipilih pengguna sama dengan nama yang tercatat di penugasan.
     *
     * @return array<int, array{nama: string, peran: string, kamar: string, mulai: string}>
     */
    public function staff(): array
    {
        $asrama = (string) $this->dormitory->name;

        // Penugasan jabatan dicari lebih dulu; wali kamar dari penugasan kamar.
        // Wali kamar yang juga tercatat sebagai staf jabatan tidak didaftarkan
        // dua kali, tetapi kamarnya tetap dicantumkan.
        $wali = DB::table('room_supervisors as rs')
            ->join('users as u', 'u.id', '=', 'rs.user_id')
            ->join('dormitory_rooms as r', 'r.id', '=', 'rs.room_id')
            ->where('rs.dormitory_id', $this->dormitory->id)
            ->where('rs.status', 'active')
            ->whereNull('rs.deleted_at')
            ->whereDate('rs.start_date', '<=', today())
            ->where(fn ($q) => $q->whereNull('rs.end_date')->orWhereDate('rs.end_date', '>=', today()))
            ->orderBy('r.code')
            ->get(['u.name as nama', 'r.code as kamar', 'rs.start_date as mulai'])
            ->groupBy('nama');

        $jabatan = \App\Models\DormitoryStaffAssignment::query()
            ->with(['user:id,name', 'structuralPosition:id,name'])
            ->where('dormitory_id', $this->dormitory->id)
            ->active()
            ->get()
            ->filter(fn ($a) => $a->user)
            ->map(fn ($a) => [
                'nama' => (string) $a->user->name,
                'peran' => $a->structuralPosition?->name ?: ucwords(str_replace('_', ' ', (string) $a->position)),
                'kamar' => 'Seluruh asrama',
                'mulai' => optional($a->start_date)->toDateString() ?? '',
            ])
            ->keyBy('nama');

        foreach ($wali as $nama => $group) {
            $kamar = $group->pluck('kamar')->unique()->implode(', ');
            $mulai = substr((string) ($group->min('mulai') ?? ''), 0, 10);

            if ($jabatan->has((string) $nama)) {
                $row = $jabatan->get((string) $nama);
                $row['kamar'] = $kamar !== '' ? $kamar : $row['kamar'];
                $jabatan->put((string) $nama, $row);

                continue;
            }

            $jabatan->put((string) $nama, [
                'nama' => (string) $nama,
                'peran' => 'Wali Kamar',
                'kamar' => $kamar,
                'mulai' => $mulai,
            ]);
        }

        if ($jabatan->isEmpty()) {
            $jabatan->put($asrama, [
                'nama' => '— belum ada data —',
                'peran' => 'Belum ada wali kamar/staf asrama tercatat',
                'kamar' => '—',
                'mulai' => '',
            ]);
        }

        return $jabatan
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
