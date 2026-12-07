<?php

namespace App\Exports\BukuNilai;

use App\Exports\BukuNilai\Sheets\CatatanGuruSheet;
use App\Exports\BukuNilai\Sheets\FormatifSheet;
use App\Exports\BukuNilai\Sheets\LegerSheet;
use App\Exports\BukuNilai\Sheets\MapelSheet;
use App\Exports\BukuNilai\Sheets\PenghargaanSheet;
use App\Exports\BukuNilai\Sheets\PresensiSheet;
use App\Exports\BukuNilai\Sheets\SumatifSheet;
use App\Exports\BukuNilai\Sheets\TahfidzSheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Workbook Buku Nilai: satu sheet untuk setiap tab UI.
 *
 * Urutan sheet mengikuti alur kerja guru: presensi → nilai → formatif →
 * penghargaan → catatan, lalu leger rombel dan satu sheet per mapel.
 */
class BukuNilaiExport implements Export, WithMultipleSheets
{
    /**
     * @param  array{wizard: array<string, mixed>, leger: ?array, mapel: list<array{data: array, title: string}>}  $datasets
     */
    public function __construct(private array $datasets) {}

    public function sheets(): array
    {
        $sheets = [];
        $wizard = $this->datasets['wizard'] ?? [];
        $info = $wizard['info'] ?? [];

        if (! empty($wizard['presensi'])) {
            $sheets[] = new PresensiSheet($wizard['presensi'], $info);
        }

        if (! empty($wizard['sumatif'])) {
            $sheets[] = new SumatifSheet($wizard['sumatif'], $info);
        }

        if (! empty($wizard['tahfidz'])) {
            $sheets[] = new TahfidzSheet($wizard['tahfidz'], $info);
        }

        if (! empty($wizard['formatif'])) {
            $sheets[] = new FormatifSheet($wizard['formatif'], $info);
        }

        if (! empty($wizard['penghargaan'])) {
            $sheets[] = new PenghargaanSheet($wizard['penghargaan'], $info);
        }

        if (! empty($wizard['catatan'])) {
            $sheets[] = new CatatanGuruSheet($wizard['catatan'], $info);
        }

        $leger = $this->datasets['leger'] ?? null;

        if (is_array($leger)) {
            if (! empty($leger['sts'])) {
                $sheets[] = new LegerSheet($leger['sts']);
            }
            if (! empty($leger['sas'])) {
                $sheets[] = new LegerSheet($leger['sas']);
            }
        }

        foreach ($this->datasets['mapel'] ?? [] as $row) {
            $sheets[] = new MapelSheet($row['data'], $info, $row['title']);
        }

        return $sheets;
    }
}
