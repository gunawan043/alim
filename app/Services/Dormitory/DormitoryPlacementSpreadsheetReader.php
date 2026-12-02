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
