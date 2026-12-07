<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Penghargaan Akademik" — mengikuti wizard5.blade.php:
 * # · NIS · Nama Siswa · Jujur · Disiplin · Peduli · Adab · Kehadiran · Keaktifan · NR Final
 */
class PenghargaanSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->totalColumns = 10;
        $this->infoMid = 5;
        $this->headerEndRow = 7;
        $this->dataStartRow = 8;
        $this->textColumns = [1];
        $this->centerColumns = [3, 4, 5, 6, 7, 8, 9];
    }

    public function title(): string
    {
        return 'Penghargaan Akademik';
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'PENGHARGAAN AKADEMIK — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        $rows[] = [
            '#', 'NIS', 'Nama Siswa', 'Jujur', 'Disiplin', 'Peduli',
            'Adab', 'Kehadiran', 'Keaktifan', 'NR Final',
        ];

        foreach ($this->data['students'] as $i => $history) {
            $p = $this->data['map'][$history->student_id] ?? null;

            $rows[] = $this->padRow([
                $i + 1,
                (string) ($history->student?->nis ?? ''),
                $history->student?->name ?? '',
                $p?->jujur,
                $p?->disiplin,
                $p?->peduli,
                $p?->adab,
                $p?->kehadiran,
                $p?->keaktifan,
                $p?->nr_final,
            ]);
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5, 'B' => 15, 'C' => 32,
            'D' => 9, 'E' => 9, 'F' => 9, 'G' => 9,
            'H' => 11, 'I' => 11, 'J' => 10,
        ];
    }

    public function registerEvents(): array
    {
        return [
            \Maatwebsite\Excel\Events\AfterSheet::class => function ($event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet);
                $this->styleHeaders($sheet);
            },
        ];
    }

    private function styleHeaders(Worksheet $sheet): void
    {
        $this->groupHeader($sheet, 0, 2, self::FILL_IDENTITY);
        $this->groupHeader($sheet, 3, 8, self::FILL_OK);
        $this->groupHeader($sheet, 9, 9, self::FILL_WARNING);
    }
}
