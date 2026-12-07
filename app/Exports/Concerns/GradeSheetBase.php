<?php

namespace App\Exports\Concerns;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Kerangka sheet nilai: judul, blok info 4 baris, header tabel, dan area data.
 *
 * Bagian generiknya SENGAJA disalin dari App\Exports\LegerExport::styleSheet()
 * alih-alih memfaktorkan ulang kelas itu: LegerExport sudah dipakai di produksi
 * untuk mencetak leger, dan aritmetika indeks kolomnya sensitif. Bila tampilan
 * bersama berubah, ubah di sini dan di LegerExport sekaligus.
 *
 * Tata letak baku:
 *   baris 1        judul (merge penuh)
 *   baris 2-5      info: label | nilai | label | nilai
 *   baris 6        jarak (tinggi 8)
 *   baris 7..N     header tabel (boleh lebih dari satu baris)
 *   baris N+1..    data
 */
abstract class GradeSheetBase implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    /** Warna grup kolom — sama dengan palet LegerExport. */
    public const FILL_IDENTITY = 'D9D9D9';

    public const FILL_AGAMA = 'D9EAD3';

    public const FILL_UMUM = 'CFE2F3';

    public const FILL_WARNING = 'FFF2CC';

    public const FILL_INFO = 'E4DFEC';

    public const FILL_PRESENSI = 'FCE4D6';

    public const FILL_OK = 'E2EFDA';

    public const FILL_LABEL = 'F2F2F2';

    protected int $totalColumns = 1;

    protected int $infoMid = 1;

    protected int $headerStartRow = 7;

    protected int $headerEndRow = 7;

    protected int $dataStartRow = 8;

    /** Jumlah kolom identitas yang dibekukan di kiri (0 = tanpa freeze). */
    protected int $freezeColumns = 3;

    /** Indeks kolom (0-based) yang ditampilkan sebagai teks, mis. NIS. */
    protected array $textColumns = [];

    /** Indeks kolom (0-based) yang angkanya rata tengah. */
    protected array $centerColumns = [];

    /** Indeks kolom (0-based) yang teksnya dibungkus (wrap). */
    protected array $wrapColumns = [];

    /** Nama tab sheet. */
    abstract public function title(): string;

    /**
     * Susun baris sheet. Anak kelas memanggil beginRows() lalu menambahkan
     * baris header dan baris data.
     *
     * @return list<array<int, mixed>>
     */
    abstract public function array(): array;

    public function columnWidths(): array
    {
        $widths = [
            'A' => 5,
            'B' => 15,
            'C' => 30,
        ];

        for ($i = 3; $i < $this->totalColumns; $i++) {
            $widths[$this->letter($i)] = 10;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $this->styleSheet($event->sheet->getDelegate());
            },
        ];
    }

    /**
     * Lima baris pembuka: judul + empat baris info. Baris ke-6 kosong.
     *
     * @param  list<array{0: string, 1: mixed, 2: string, 3: mixed}>  $info
     * @return list<array<int, mixed>>
     */
    protected function beginRows(string $title, array $info): array
    {
        $rows = [$this->padRow([$title])];

        foreach (array_slice($info, 0, 4) as $pair) {
            $rows[] = $this->infoRow($pair[0], $pair[1], $pair[2], $pair[3]);
        }

        while (count($rows) < 5) {
            $rows[] = $this->infoRow('', '', '', '');
        }

        $rows[] = $this->blankRow();

        return $rows;
    }

    protected function styleSheet(Worksheet $sheet): void
    {
        $lastCol = $this->letter($this->totalColumns - 1);

        $sheet->getParent()?->getDefaultStyle()->getFont()->setName('Cambria')->setSize(11);

        // Judul
        $this->merge($sheet, 0, $this->totalColumns - 1, 1, 1);
        $sheet->getStyle('A1:'.$lastCol.'1')->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // Blok info. Border dipasang sebelum merge agar garis tabel ikut terbawa.
        $sheet->getStyle('A2:'.$lastCol.'5')->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        for ($r = 2; $r <= 5; $r++) {
            $this->merge($sheet, 0, 1, $r, $r);
            $this->merge($sheet, 2, $this->infoMid, $r, $r);
            $this->merge($sheet, $this->infoMid + 1, $this->infoMid + 2, $r, $r);
            $this->merge($sheet, $this->infoMid + 3, $this->totalColumns - 1, $r, $r);
            $sheet->getRowDimension($r)->setRowHeight(22);
        }

        $sheet->getStyle('A2:'.$lastCol.'5')->applyFromArray([
            'font' => ['name' => 'Cambria', 'size' => 11],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        $sheet->getStyle('A2:B5')->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::FILL_LABEL]],
        ]);

        $label2Start = $this->letter($this->infoMid + 1);
        $label2End = $this->letter($this->infoMid + 2);
        $sheet->getStyle($label2Start.'2:'.$label2End.'5')->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::FILL_LABEL]],
        ]);

        // Terapkan ulang setelah fill: merged cell bisa kehilangan border.
        $sheet->getStyle('A2:'.$lastCol.'5')->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        $sheet->getRowDimension(6)->setRowHeight(8);

        // Header tabel
        $sheet->getStyle('A'.$this->headerStartRow.':'.$lastCol.$this->headerEndRow)->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 11],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        // Area data
        $lastRow = $sheet->getHighestRow();

        if ($lastRow >= $this->dataStartRow) {
            $dataRange = 'A'.$this->dataStartRow.':'.$lastCol.$lastRow;

            $sheet->getStyle($dataRange)->applyFromArray([
                'font' => ['name' => 'Cambria', 'size' => 11],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $sheet->getStyle('A'.$this->dataStartRow.':A'.$lastRow)
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            foreach ($this->centerColumns as $col) {
                $letter = $this->letter($col);
                $sheet->getStyle($letter.$this->dataStartRow.':'.$letter.$lastRow)
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle($letter.$this->dataStartRow.':'.$letter.$lastRow)
                    ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
            }

            foreach ($this->textColumns as $col) {
                $letter = $this->letter($col);
                $sheet->getStyle($letter.$this->dataStartRow.':'.$letter.$lastRow)
                    ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            foreach ($this->wrapColumns as $col) {
                $letter = $this->letter($col);
                $sheet->getStyle($letter.$this->dataStartRow.':'.$letter.$lastRow)
                    ->getAlignment()->setWrapText(true);
            }

            for ($r = $this->dataStartRow; $r <= $lastRow; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(22);
            }
        }

        foreach (range($this->headerStartRow, $this->headerEndRow) as $r) {
            $sheet->getRowDimension($r)->setRowHeight($r === $this->headerStartRow ? 28 : 24);
        }

        if ($this->freezeColumns > 0) {
            $sheet->freezePane($this->letter($this->freezeColumns).$this->dataStartRow);
        }

        $sheet->setShowGridLines(false);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($this->headerStartRow, $this->headerEndRow);
    }

    // ── Helper penyusunan baris ─────────────────────────────────────

    protected function blankRow(): array
    {
        return array_fill(0, $this->totalColumns, null);
    }

    protected function infoRow(string $label1, mixed $value1, string $label2, mixed $value2): array
    {
        $row = $this->blankRow();
        $mid = $this->infoMid;

        $row[0] = $label1;
        $row[2] = $value1;
        $row[$mid + 1] = $label2;
        $row[$mid + 3] = $value2;

        return $row;
    }

    protected function padRow(array $row): array
    {
        return array_pad($row, $this->totalColumns, null);
    }

    protected function letter(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index + 1);
    }

    protected function merge(Worksheet $sheet, int $startCol, int $endCol, int $startRow, int $endRow): void
    {
        if ($startCol === $endCol && $startRow === $endRow) {
            return;
        }

        $sheet->mergeCells(
            $this->letter($startCol).$startRow.':'.$this->letter($endCol).$endRow
        );
    }

    protected function fillRange(Worksheet $sheet, int $startCol, int $endCol, int $startRow, int $endRow, string $rgb): void
    {
        $sheet->getStyle(
            $this->letter($startCol).$startRow.':'.$this->letter($endCol).$endRow
        )->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
    }

    /**
     * Merge satu baris header dan beri warna grup.
     */
    protected function groupHeader(Worksheet $sheet, int $startCol, int $endCol, string $rgb): void
    {
        $this->merge($sheet, $startCol, $endCol, $this->headerStartRow, $this->headerStartRow);
        $this->fillRange($sheet, $startCol, $endCol, $this->headerStartRow, $this->headerStartRow, $rgb);
    }

    /**
     * Merge vertikal untuk kolom yang tidak punya sub-header.
     */
    protected function verticalHeader(Worksheet $sheet, int $col, string $rgb = self::FILL_IDENTITY): void
    {
        $this->merge($sheet, $col, $col, $this->headerStartRow, $this->headerEndRow);
        $this->fillRange($sheet, $col, $col, $this->headerStartRow, $this->headerEndRow, $rgb);
    }
}
