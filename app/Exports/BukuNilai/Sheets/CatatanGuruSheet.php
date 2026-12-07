<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Catatan Guru" — mengikuti wizard6.blade.php:
 * # · Tanggal · Catatan Peserta Didik · Catatan Pembelajaran
 *
 * Teks catatan ditulis UTUH; pemotongan hanya ada di tabel UI.
 */
class CatatanGuruSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->totalColumns = 4;
        $this->infoMid = 2;
        $this->headerEndRow = 7;
        $this->dataStartRow = 8;
        $this->freezeColumns = 0;
        $this->centerColumns = [0, 1];
        $this->wrapColumns = [2, 3];
    }

    public function title(): string
    {
        return 'Catatan Guru';
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'CATATAN GURU — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        $rows[] = ['#', 'Tanggal', 'Catatan Peserta Didik', 'Catatan Pembelajaran'];

        foreach ($this->data['rows'] as $i => $row) {
            $rows[] = $this->padRow([
                $i + 1,
                $row->note_date?->format('d/m/Y') ?? '',
                (string) ($row->student_note ?? ''),
                (string) ($row->learning_note ?? ''),
            ]);
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 5, 'B' => 13, 'C' => 70, 'D' => 70];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet);
                $this->styleHeaders($sheet);
                $this->autoHeight($sheet);
            },
        ];
    }

    private function styleHeaders(Worksheet $sheet): void
    {
        $this->groupHeader($sheet, 0, 1, self::FILL_IDENTITY);
        $this->groupHeader($sheet, 2, 2, self::FILL_UMUM);
        $this->groupHeader($sheet, 3, 3, self::FILL_AGAMA);
    }

    /**
     * Catatan panjang: biarkan baris tumbuh mengikuti isi.
     */
    private function autoHeight(Worksheet $sheet): void
    {
        $lastRow = $sheet->getHighestRow();

        for ($r = $this->dataStartRow; $r <= $lastRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(-1);
        }
    }
}
