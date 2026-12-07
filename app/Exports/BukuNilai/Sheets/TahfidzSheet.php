<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Nilai Tahfidz" — mengikuti partials/tabel-isian-tahfidz.blade.php:
 * # · NIS · Nama Siswa · NPT · Ziyadah · Rabt · Tikrar · STS · SAS ·
 * Nilai Rapor STS · Nilai Rapor SAS · Total Hafalan · KKM
 */
class TahfidzSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->totalColumns = 13;
        $this->infoMid = 6;
        $this->headerEndRow = 7;
        $this->dataStartRow = 8;
        $this->textColumns = [1];
        $this->centerColumns = range(3, 12);
    }

    public function title(): string
    {
        return 'Nilai Tahfidz';
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'NILAI TAHFIDZ — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        $rows[] = [
            '#', 'NIS', 'Nama Siswa', 'NPT', 'Ziyadah', 'Rabt', 'Tikrar',
            'STS', 'SAS', 'Nilai Rapor STS', 'Nilai Rapor SAS',
            'Total Hafalan (halaman)', 'KKM',
        ];

        $kkm = $this->data['kkm'] ?? null;
        $rows_ = $this->data['rows'] ?? [];

        foreach ($rows_ as $i => $row) {
            $member = $row['member'] ?? [];
            $score = $row['score'] ?? null;
            $auto = $row['auto'] ?? [];

            $nilai = [
                'npt' => $score?->npt ?? ($auto['npt'] ?? null),
                'ziyadah' => $score?->ziyadah,
                'rabt' => $score?->rabt,
                'tikrar' => $score?->tikrar ?? ($auto['tikrar'] ?? null),
                'sts' => $score?->sts,
                'sas' => $score?->sas,
            ];

            $rows[] = $this->padRow([
                $i + 1,
                (string) ($member['nis'] ?? ''),
                $member['name'] ?? '',
                $this->num($nilai['npt']),
                $this->num($nilai['ziyadah']),
                $this->num($nilai['rabt']),
                $this->num($nilai['tikrar']),
                $this->num($nilai['sts']),
                $this->num($nilai['sas']),
                $this->num($score?->rapor_sts),
                $this->num($score?->rapor_sas),
                $this->num($score?->total_hafalan),
                $this->status($score, $kkm),
            ]);
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5, 'B' => 15, 'C' => 30,
            'D' => 8, 'E' => 9, 'F' => 8, 'G' => 8,
            'H' => 8, 'I' => 8, 'J' => 12, 'K' => 12,
            'L' => 14, 'M' => 12,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet);
                $this->styleHeaders($sheet);
            },
        ];
    }

    private function styleHeaders(Worksheet $sheet): void
    {
        foreach ([0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12] as $col) {
            $this->verticalHeader($sheet, $col, match (true) {
                $col <= 2 => self::FILL_IDENTITY,
                $col <= 6 => self::FILL_WARNING,
                $col <= 8 => self::FILL_AGAMA,
                $col <= 10 => self::FILL_UMUM,
                $col === 11 => self::FILL_OK,
                default => self::FILL_PRESENSI,
            });
        }
    }

    private function num(mixed $value): float|int|string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return (float) $value;
    }

    private function status($score, mixed $kkm): string
    {
        if ($kkm === null || $score === null) {
            return '–';
        }

        $final = $score->nr_final ?? null;

        if ($final === null) {
            return '–';
        }

        return (float) $final >= (float) $kkm ? 'Lulus' : 'Tidak Lulus';
    }
}
