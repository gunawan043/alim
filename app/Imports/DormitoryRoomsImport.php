<?php

namespace App\Imports;

use App\Models\AssetBuilding;
use App\Models\Dormitory;
use App\Models\DormitoryRoom;
use App\Models\DormitoryWing;
use App\Support\TransaksiKunci;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Import kamar asrama dari berkas template "Gedung & Kamar"
 * (DormitoryRoomsTemplateExport): satu baris per kamar.
 *
 * Aturan:
 * - Gedung mengikuti master Sarpras (asset_buildings, jenis asrama) pada
 *   satuan kerja asrama. Gedung yang tidak ada di master ditolak barisnya —
 *   asrama tidak membuat gedung baru.
 * - Blok/lantai (dormitory_wings) dicari dari gedung + lantai; bila belum ada
 *   dibuat otomatis dengan nama "Nama Gedung — Lantai N" dan asset_building_id.
 * - Kode kamar (kode_kamar) boleh kosong: dibuat otomatis KM-PA-0001 (putra)
 *   atau KM-PI-0001 (putri) melanjutkan nomor terakhir asrama tersebut.
 * - Kode kamar yang sudah dipakai asrama lain (kolom code unik global) atau
 *   asrama yang sama tetapi dengan kamar lain dilewati dan dilaporkan.
 */
class DormitoryRoomsImport implements ToCollection
{
    /** Baris header template kamar (baris 1–2 adalah judul). */
    public const HEADER_ROW = 3;

    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    /** @var array<int, string> */
    public array $errors = [];

    /** @var array<string, DormitoryWing> */
    private array $wings = [];

    /** @var array<string, AssetBuilding> */
    private array $buildings = [];

    private string $defaultGender;

    private int $autoNumber = 0;

    public function __construct(
        private readonly string $dormitoryId,
        string $defaultGender,
        private readonly ?string $userId = null,
    ) {
        $this->defaultGender = in_array($defaultGender, ['putra', 'putri'], true) ? $defaultGender : 'putra';
    }

    public function collection(Collection $rows): void
    {
        $rows = $rows->map(fn ($row) => $row instanceof Collection ? $row->toArray() : (array) $row)->values();

        $headerIndex = $this->headerRowIndex($rows);
        if ($headerIndex === null) {
            $this->errors[] = 'Header kolom tidak ditemukan. Pastikan memakai template Gedung & Kamar (baris 3 berisi nama kolom).';

            return;
        }

        $columns = $this->columnMap($rows[$headerIndex]);

        if (! isset($columns['kode_kamar'], $columns['nama_kamar'], $columns['kapasitas'])) {
            $this->errors[] = 'Kolom wajib tidak lengkap: kode_kamar, nama_kamar, kapasitas.';

            return;
        }

        $dataRows = [];

        foreach ($rows as $index => $raw) {
            if ($index <= $headerIndex || ! is_array($raw)) {
                continue;
            }

            $row = $this->rowValues($raw, $columns);

            // Baris kosong (atau sisa catatan template) dilewati tanpa pesan.
            if ($row['kode_kamar'] === '' && $row['nama_kamar'] === '' && $row['kode_gedung'] === '' && $row['nama_gedung'] === '') {
                continue;
            }

            $dataRows[] = ['number' => $index + 1, 'data' => $row];
        }

        if ($dataRows === []) {
            return;
        }

        TransaksiKunci::jalankan(function () use ($dataRows) {
            $this->autoNumber = $this->lastAutoNumber();

            foreach ($dataRows as $entry) {
                try {
                    $this->processRow($entry['data']);
                } catch (\Throwable $e) {
                    $this->skipped++;
                    $this->errors[] = 'Baris '.$entry['number'].': '.$e->getMessage();
                }
            }
        });
    }

    private function processRow(array $data): void
    {
        $roomCode = $data['kode_kamar'];
        $roomName = $data['nama_kamar'];
        $capacity = (int) $data['kapasitas'];

        if ($roomName === '') {
            throw new \RuntimeException('Nama kamar wajib diisi.');
        }

        if (mb_strlen($roomName) > 100) {
            throw new \RuntimeException('Nama kamar maksimal 100 karakter.');
        }

        if ($capacity < 1) {
            throw new \RuntimeException('Kapasitas kamar minimal 1.');
        }

        $building = $this->resolveBuilding($data['kode_gedung'], $data['nama_gedung']);
        $floor = $this->resolveFloor($data['lantai']);

        $room = null;
        if ($roomCode !== '') {
            if (mb_strlen($roomCode) > 20) {
                throw new \RuntimeException('Kode kamar maksimal 20 karakter.');
            }

            $room = DormitoryRoom::query()->where('code', $roomCode)->first();

            if ($room && $room->dormitory_id !== $this->dormitoryId) {
                throw new \RuntimeException("Kode kamar '{$roomCode}' sudah dipakai di asrama lain.");
            }
        } else {
            $roomCode = $this->generateRoomCode();
        }

        $wing = $this->resolveWing($building, $floor);

        $payload = [
            'wing_id' => $wing->id,
            'name' => $roomName,
            'floor' => $floor,
            'gender' => $this->normalizeGender($data['gender']),
            'capacity' => $capacity,
            'room_type' => $this->normalizeRoomType($data['tipe_kamar']),
            'facility_notes' => $data['catatan'] !== '' ? $data['catatan'] : null,
            'is_active' => $this->normalizeBoolean($data['aktif']),
        ];

        if ($room) {
            $room->update($payload);
            $this->updated++;

            return;
        }

        DormitoryRoom::create(array_merge($payload, [
            'dormitory_id' => $this->dormitoryId,
            'code' => $roomCode,
        ]));
        $this->created++;
    }

    /**
     * Gedung dari master Sarpras pada satuan kerja asrama. Kode dicocokkan
     * lebih dulu, lalu nama (tanpa membedakan huruf besar/kecil).
     */
    private function resolveBuilding(string $code, string $name): AssetBuilding
    {
        if ($code === '' && $name === '') {
            throw new \RuntimeException('Kode atau nama gedung wajib diisi.');
        }

        $key = mb_strtolower($code !== '' ? $code : $name);
        if (isset($this->buildings[$key])) {
            return $this->buildings[$key];
        }

        $query = AssetBuilding::query()
            ->where('is_active', true)
            ->where('building_type', 'asrama')
            ->where(fn ($q) => $q->whereNull('school_id')
                ->orWhere('school_id', Dormitory::whereKey($this->dormitoryId)->value('school_id')));

        $building = null;

        if ($code !== '') {
            $building = (clone $query)->whereRaw('UPPER(building_code) = ?', [mb_strtoupper($code)])->first();
        }

        if (! $building && $name !== '') {
            $building = (clone $query)->whereRaw('LOWER(building_name) = ?', [mb_strtolower($name)])->first();
        }

        if (! $building) {
            throw new \RuntimeException(
                'Gedung "'.($name !== '' ? $name : $code).'" tidak ada di master Sarpras satuan kerja asrama. '
                .'Gedung ditetapkan URT melalui modul Sarpras; perbaiki kode/nama gedung lalu unggah ulang.'
            );
        }

        return $this->buildings[$key] = $building;
    }

    private function resolveFloor(string $lantai): int
    {
        if ($lantai !== '' && is_numeric($lantai)) {
            return max(1, (int) $lantai);
        }

        // Tanpa lantai: pakai lantai 1 — blok dasar gedung.
        return 1;
    }

    /**
     * Blok = gedung + lantai. Nama blok selalu diturunkan dari gedung Sarpras
     * + lantai, sama dengan form Lantai Blok.
     */
    private function resolveWing(AssetBuilding $building, int $floor): DormitoryWing
    {
        $key = $building->id.'|'.$floor;
        if (isset($this->wings[$key])) {
            return $this->wings[$key];
        }

        $wing = DormitoryWing::query()
            ->where('dormitory_id', $this->dormitoryId)
            ->where('asset_building_id', $building->id)
            ->where('floor', $floor)
            ->first();

        if (! $wing) {
            // Blok lama (sebelum asset_building_id diisi) dicocokkan dari nama.
            $wing = DormitoryWing::query()
                ->where('dormitory_id', $this->dormitoryId)
                ->whereNull('asset_building_id')
                ->where('floor', $floor)
                ->get()
                ->first(fn (DormitoryWing $w) => mb_strtolower(trim(explode(' — ', (string) $w->name)[0])) === mb_strtolower((string) $building->building_name));

            if ($wing) {
                $wing->update(['asset_building_id' => $building->id]);
            }
        }

        if (! $wing) {
            $wing = DormitoryWing::query()
                ->where('dormitory_id', $this->dormitoryId)
                ->where('asset_building_id', $building->id)
                ->where('floor', $floor)
                ->first();
        }

        if (! $wing) {
            $wing = DormitoryWing::create([
                'dormitory_id' => $this->dormitoryId,
                'asset_building_id' => $building->id,
                'code' => $this->uniqueWingCode($building->building_code ?: $building->building_name, $floor),
                'name' => $building->building_name.' — Lantai '.$floor,
                'floor' => $floor,
                'gender' => $this->defaultGender,
                'capacity' => 0,
                'total_rooms' => 0,
                'is_active' => true,
                'notes' => 'Dibuat dari import kamar',
            ]);
        }

        return $this->wings[$key] = $wing;
    }

    /**
     * Kode blok mengikuti kode gedung Sarpras; lantai > 1 diberi akhiran
     * "-L{n}" bila kode itu sudah dipakai lantai lain, contoh GD-PA-01-L2.
     */
    private function uniqueWingCode(string $base, int $floor): string
    {
        $base = Str::upper(Str::limit(trim($base), 18, '')) ?: 'GEDUNG';
        $code = $floor > 1 ? Str::upper(Str::limit($base, 15, '')).'-L'.$floor : $base;

        if ($floor > 1 && DormitoryWing::where('dormitory_id', $this->dormitoryId)->where('code', $code)->exists()) {
            $code = $base;
        }

        $counter = 2;
        while (DormitoryWing::where('dormitory_id', $this->dormitoryId)->where('code', $code)->exists()) {
            $code = Str::upper(Str::limit($base, 15, '')).'-'.$counter++;
        }

        return $code;
    }

    /**
     * Kode kamar otomatis: KM-PA-0001 untuk putra, KM-PI-0001 untuk putri.
     */
    private function generateRoomCode(): string
    {
        $prefix = 'KM-'.($this->defaultGender === 'putri' ? 'PI' : 'PA').'-';

        do {
            $this->autoNumber++;
            $code = $prefix.str_pad((string) $this->autoNumber, 4, '0', STR_PAD_LEFT);
        } while (DormitoryRoom::where('code', $code)->exists());

        return $code;
    }

    private function lastAutoNumber(): int
    {
        $prefix = 'KM-'.($this->defaultGender === 'putri' ? 'PI' : 'PA').'-';

        $last = DormitoryRoom::query()
            ->where('dormitory_id', $this->dormitoryId)
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        if ($last && preg_match('/(\d+)$/', $last, $match)) {
            return (int) $match[1];
        }

        return 0;
    }

    private function normalizeGender(string $value): string
    {
        $value = mb_strtolower(trim($value));

        return match ($value) {
            'putri', 'p', 'perempuan', 'female' => 'putri',
            'putra', 'l', 'laki-laki', 'male' => 'putra',
            default => $this->defaultGender,
        };
    }

    /**
     * Kolom room_type di database hanya menerima reguler/khusus/isolasi/musyrif.
     */
    private function normalizeRoomType(string $value): string
    {
        $value = mb_strtolower(trim($value));

        if ($value === '') {
            return 'reguler';
        }

        if (in_array($value, ['reguler', 'khusus', 'isolasi', 'musyrif'], true)) {
            return $value;
        }

        if (str_contains($value, 'isolasi')) {
            return 'isolasi';
        }

        if (str_contains($value, 'musyrif') || str_contains($value, 'staf')) {
            return 'musyrif';
        }

        if (str_contains($value, 'tahfidz') || str_contains($value, 'tahfiz') || str_contains($value, 'khusus')) {
            return 'khusus';
        }

        return 'reguler';
    }

    private function normalizeBoolean(string $value): bool
    {
        $value = mb_strtolower(trim($value));

        if ($value === '') {
            return true;
        }

        return ! in_array($value, ['0', 'false', 'nonaktif', 'tidak', 'n', 'no'], true);
    }

    private function headerRowIndex(Collection $rows): ?int
    {
        $preferred = self::HEADER_ROW - 1;

        if (isset($rows[$preferred]) && is_array($rows[$preferred]) && isset($this->columnMap($rows[$preferred])['kode_kamar'])) {
            return $preferred;
        }

        foreach ($rows as $index => $raw) {
            if (is_array($raw) && isset($this->columnMap($raw)['kode_kamar'])) {
                return $index;
            }
        }

        // Template tanpa baris judul: baris pertama berisi header.
        if (isset($rows[0]) && is_array($rows[0])) {
            $map = $this->columnMap($rows[0]);

            if (isset($map['kode_kamar'])) {
                return 0;
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private function columnMap(array $row): array
    {
        $map = [];

        foreach ($row as $index => $heading) {
            $key = Str::of((string) $heading)
                ->lower()
                ->replace([' ', '-', '.', '/'], '_')
                ->replaceMatches('/_+/', '_')
                ->trim('_')
                ->toString();

            if ($key !== '' && ! isset($map[$key])) {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    /**
     * @return array<string, string>
     */
    private function rowValues(array $raw, array $columns): array
    {
        $value = function (string $key) use ($raw, $columns): string {
            if (! isset($columns[$key])) {
                return '';
            }

            $cell = $raw[$columns[$key]] ?? '';

            if ($cell instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                $cell = $cell->getPlainText();
            }

            return trim((string) $cell);
        };

        return [
            'kode_gedung' => $value('kode_gedung'),
            'nama_gedung' => $value('nama_gedung'),
            'kode_kamar' => $value('kode_kamar'),
            'nama_kamar' => $value('nama_kamar'),
            'kapasitas' => $value('kapasitas'),
            'lantai' => $value('lantai'),
            'tipe_kamar' => $value('tipe_kamar'),
            'gender' => $value('gender'),
            'aktif' => $value('aktif'),
            'catatan' => $value('catatan'),
        ];
    }
}
