<?php

namespace App\Services\Dormitory;

use App\Exports\DormitorySantriPlacementTemplateExport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\ToCollection;

/**
 * Membaca berkas template penempatan santri (hasil unduhan yang sudah diisi).
 *
 * Header dicari di baris 4 karena template memakai tiga baris judul. Bila
 * posisinya bergeser (pengguna menambah/menghapus baris), baris pertama yang
 * memuat header "NISN" dipakai sebagai acuan — supaya isian tidak seluruhnya
 * ditolak hanya karena susunan baris berubah.
 */
class DormitoryPlacementSpreadsheetReader
{
    /**
     * @return array<int, array{row: int, nisn: string, nama: string, km: string}>
     */
    public function read(UploadedFile $file): array
    {
        $sheets = Excel::toArray(new class implements ToCollection
        {
            public function collection(\Illuminate\Support\Collection $rows): void {}
        }, $file);

        $rows = $sheets[0] ?? [];
        if (empty($rows)) {
            return [];
        }

        $headerRowIndex = $this->headerRowIndex($rows);
        if ($headerRowIndex === null) {
            return [];
        }

        $columns = $this->columnMap($rows[$headerRowIndex]);
        if (! isset($columns['nisn'], $columns['km'])) {
            return [];
        }

        $output = [];

        foreach (array_slice($rows, $headerRowIndex + 1, null, true) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $value = fn (string $key) => isset($columns[$key])
                ? trim((string) ($raw[$columns[$key]] ?? ''))
                : '';

            $nisn = $value('nisn');
            $nama = $value('nama');
            $km = $value('km');

            if ($nisn === '' && $nama === '' && $km === '') {
                continue;
            }

            $output[] = [
                'row' => $index + 1,
                'nisn' => $nisn,
                'nama' => $nama,
                'km' => $km,
            ];
        }

        return $output;
    }

    /**
     * Baca lembar PILIHAN_KAMAR: daftar kamar yang dipakai sebagai rencana
     * kamar baru. Kolom KM boleh berisi nama kamar (mis. "28") atau kode
     * kamar; yang dipakai adalah nama kamar + gedung + lantai + blok +
     * kapasitas. Baris berjudul/ringkasan yang tidak memuat nama kamar atau
     * gedung dilewati.
     *
     * @return array<int, array{nama: string, kode: string, gedung: string, lantai: int, blok: string, kapasitas: int, tipe: string}>
     */
    public function readRoomPlans(UploadedFile $file): array
    {
        $spreadsheet = $this->loadSpreadsheet($file);

        if (! $spreadsheet) {
            return [];
        }

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (mb_strtoupper(trim($sheet->getTitle())) !== 'PILIHAN_KAMAR') {
                continue;
            }

            $rows = $sheet->toArray(null, true, false, false);

            $headerIndex = $this->roomPlanHeaderRowIndex($rows);
            if ($headerIndex === null) {
                return [];
            }

            $columns = $this->columnMap($rows[$headerIndex]);
            $plans = [];

            foreach (array_slice($rows, $headerIndex + 1, null, true) as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                $value = fn (string $key) => isset($columns[$key])
                    ? trim((string) ($raw[$columns[$key]] ?? ''))
                    : '';

                $nama = $value('nama_kamar') !== '' ? $value('nama_kamar') : $value('nama');
                if ($nama === '') {
                    // Template bawaan menaruh nama kamar di kolom KM (bukan kode).
                    $nama = $value('km');
                }
                $gedung = $value('gedung');

                if ($nama === '' || $gedung === '') {
                    continue;
                }

                $plans[] = [
                    'nama' => $nama,
                    // Kolom KM di template berisi nama kamar, bukan kode; kode
                    // kamar asli tidak tersedia di sheet PILIHAN_KAMAR.
                    'kode' => $value('kode_kamar') !== '' ? $value('kode_kamar') : '',
                    'gedung' => $gedung,
                    'lantai' => $value('lantai') !== '' ? (int) $value('lantai') : 1,
                    'blok' => $value('blok'),
                    'kapasitas' => $value('kapasitas') !== '' ? (int) $value('kapasitas') : 0,
                    'tipe' => $value('tipe_kamar') !== '' ? $value('tipe_kamar') : $value('tipe'),
                ];
            }

            return $plans;
        }

        return [];
    }

    private function loadSpreadsheet(UploadedFile $file): ?\PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        try {
            $extension = strtolower($file->getClientOriginalExtension());
            $reader = $extension === 'csv'
                ? \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Csv')
                : \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file->getRealPath());

            $reader->setReadDataOnly(true);

            if ($extension === 'csv') {
                $reader->setInputEncoding('UTF-8');
            }

            return $reader->load($file->getRealPath());
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function roomPlanHeaderRowIndex(array $rows): ?int
    {
        foreach ($rows as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $map = $this->columnMap($raw);

            if (isset($map['gedung']) && (isset($map['nama']) || isset($map['nama_kamar']) || isset($map['km']))) {
                return $index;
            }
        }

        return null;
    }

    private function headerRowIndex(array $rows): ?int
    {
        $preferred = DormitorySantriPlacementTemplateExport::HEADER_ROW - 1;

        if (isset($rows[$preferred]) && isset($this->columnMap($rows[$preferred])['nisn'])) {
            return $preferred;
        }

        foreach ($rows as $index => $raw) {
            if (is_array($raw) && isset($this->columnMap($raw)['nisn'])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return array<string, int> kunci -> indeks kolom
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
}
