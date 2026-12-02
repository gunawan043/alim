<?php

namespace App\Exports;

use App\Models\Dormitory;
use App\Services\Dormitory\DormitoryPlacementReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template import penempatan santri yang SUDAH terisi data lama.
 *
 * Pengguna hanya mengisi sel kosong (santri yang belum mendapat kamar) lalu
 * mengunggah kembali berkas yang sama. Kolom KM memakai dropdown berisi kode
 * kamar asrama; gedung/lantai/blok/wali kamar/koordinator terisi otomatis di
 * Excel lewat rumus, sehingga tidak diisi manual.
 *
 * Header tabel ada di baris 4 dan baris pertama data di baris 5. Kedua
 * konstanta ini dipakai juga oleh pembaca import.
 */
class DormitorySantriPlacementTemplateExport
{
    public const HEADER_ROW = 4;

    public const FIRST_DATA_ROW = 5;

    public const HEADERS = ['NO', 'NISN', 'NAMA', 'ROMBEL', 'GEDUNG', 'LANTAI', 'BLOK', 'KM', 'WALI KAMAR', 'KOORDINATOR'];

    private const WIDTHS = [6, 16, 34, 22, 26, 8, 18, 14, 24, 24];

    private DormitoryPlacementReader $reader;

    public function __construct(private readonly Dormitory $dormitory)
    {
        $this->reader = new DormitoryPlacementReader($dormitory);
    }

    public function download(string $filename = 'template_penempatan_santri.xlsx'): BinaryFileResponse
    {
        $students = $this->reader->students();
        $rooms = $this->reader->rooms();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('PENEMPATAN');

        $this->writeHeader($sheet, $students->count());

        $firstDataRow = self::FIRST_DATA_ROW;
        $lastDataRow = $firstDataRow + max(0, $students->count() - 1);
        $referenceLastRow = max(2, $rooms->count() + 1);

        $this->writeReferenceSheet($spreadsheet, $rooms);
        $this->writeBuildingsSheet($spreadsheet);
        $this->writeStaffSheet($spreadsheet);

        foreach ($students->values() as $index => $row) {
            $excelRow = $firstDataRow + $index;

            $sheet->setCellValue('A'.$excelRow, $index + 1);
            $sheet->setCellValueExplicit('B'.$excelRow, $row['nisn'], DataType::TYPE_STRING);
            $sheet->setCellValue('C'.$excelRow, $row['nama']);
            $sheet->setCellValue('D'.$excelRow, $row['rombel']);
            $sheet->setCellValue('H'.$excelRow, $row['km']);

            // Gedung, lantai, blok, wali kamar, koordinator selalu diturunkan
            // dari KM, sehingga tidak mungkin bertentangan dengan kamarnya.
            foreach (['E' => 2, 'F' => 3, 'G' => 4, 'I' => 5, 'J' => 6] as $column => $referenceColumn) {
                $sheet->setCellValue(
                    $column.$excelRow,
                    '=IFERROR(VLOOKUP($H'.$excelRow.',PILIHAN_KAMAR!$A$2:$F$'.$referenceLastRow.','.$referenceColumn.',FALSE),"")'
                );
            }

            $sheet->getStyle('A'.$excelRow.':J'.$excelRow)->applyFromArray([
                'font' => ['size' => 9],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);

            // Sel yang perlu diisi pengguna: kolom KM tanpa kamar diberi dasar kuning.
            $sheet->getStyle('H'.$excelRow)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB($row['km'] !== '' ? 'FFFFFF' : 'FFF7CC');

            $sheet->getStyle('F'.$excelRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('H'.$excelRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        if ($lastDataRow >= $firstDataRow) {
            $this->addRoomDropdown($sheet, $firstDataRow, $lastDataRow, $referenceLastRow);
            $sheet->setAutoFilter('A'.self::HEADER_ROW.':J'.$lastDataRow);
        }

        foreach (self::WIDTHS as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        $sheet->freezePane('E5');
        $spreadsheet->setActiveSheetIndex(0);

        $path = storage_path('app/templates/'.$filename);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function writeHeader(Worksheet $sheet, int $studentCount): void
    {
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'TEMPLATE IMPORT PENEMPATAN SANTRI ASRAMA');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00416C']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A2',
            'Asrama: '.$this->dormitory->name.' · '.$studentCount.' santri aktif. '
            .'Baris yang sudah terisi adalah penempatan sekarang — biarkan apa adanya. '
            .'Isi kolom KM untuk santri yang belum mendapat kamar; gedung, lantai, blok, wali kamar, dan koordinator terisi otomatis.'
        );
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E6F0F8']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(30);

        $sheet->mergeCells('A3:J3');
        $sheet->setCellValue('A3',
            'Kosongkan kolom KM bila santri memang tidak mondok di asrama ini — santri tersebut akan dikeluarkan dari kamar.'
        );
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '9A3412']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        foreach (self::HEADERS as $index => $header) {
            $cell = Coordinate::stringFromColumnIndex($index + 1).self::HEADER_ROW;
            $sheet->setCellValue($cell, $header);
            $sheet->getStyle($cell)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '005981']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
            ]);
        }
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(22);
    }

    /**
     * Sheet referensi untuk dropdown KM: daftar kamar + isinya saat ini.
     */
    private function writeReferenceSheet(Spreadsheet $spreadsheet, $rooms): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('PILIHAN_KAMAR');
        $sheet->fromArray(['KM', 'GEDUNG', 'LANTAI', 'BLOK', 'WALI KAMAR', 'KOORDINATOR', 'KAPASITAS', 'TERISI'], null, 'A1');

        $rowNumber = 2;
        foreach ($rooms as $room) {
            $sheet->fromArray([
                $room['km'],
                $room['gedung'],
                $room['lantai'],
                $room['blok'],
                $room['wali_kamar'],
                $room['koordinator'],
                $room['kapasitas'],
                $room['terisi'],
            ], null, 'A'.$rowNumber);
            $rowNumber++;
        }

        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '005981']],
        ]);

        foreach (['A' => 14, 'B' => 26, 'C' => 8, 'D' => 18, 'E' => 24, 'F' => 24, 'G' => 10, 'H' => 8] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->freezePane('A2');

        $spreadsheet->setActiveSheetIndex(0);
    }

    /**
     * Ringkasan gedung → lantai → blok beserta jumlah kamar dan sisa ruang.
     *
     * Pengguna melihat dulu kemampuan setiap gedung sebelum memilih kamar di
     * sheet PILIHAN_KAMAR.
     */
    private function writeBuildingsSheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('GEDUNG & STAF');

        $rows = $this->reader->buildings();

        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'DAFTAR GEDUNG TERDAFTAR (SATUAN KERJA) & STAF ASRAMA — '.$this->dormitory->name);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '00416C']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A2', 'Seluruh gedung yang terdaftar di satuan kerja asrama ini. Baris kuning = gedung ada di sistem tetapi belum punya kamar asrama. Rincian per kamar: sheet PILIHAN_KAMAR.');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        $headers = ['KODE GEDUNG', 'GEDUNG', 'JENIS', 'LANTAI', 'KAMAR', 'KAPASITAS', 'TERISI', 'SISA RANJANG', 'KAMAR ADA RUANG', 'WALI KAMAR'];
        foreach ($headers as $index => $header) {
            $cell = Coordinate::stringFromColumnIndex($index + 1).'4';
            $sheet->setCellValue($cell, $header);
            $this->styleHeaderCell($sheet, $cell);
        }

        $rowNumber = 5;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['building_code'] ?: '—',
                $row['gedung'],
                $row['jenis'],
                $row['lantai'],
                $row['kamar'],
                $row['kapasitas'],
                $row['terisi'],
                $row['sisa_ranjang'],
                $row['kamar_kosong'],
                $row['wali_kamar'],
            ], null, 'A'.$rowNumber);

            $sheet->getStyle('A'.$rowNumber.':J'.$rowNumber)->applyFromArray([
                'font' => ['size' => 9],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);

            // Gedung yang terdaftar di master tetapi belum punya kamar asrama
            // ditandai agar pengguna tahu ia ada di sistem, hanya belum dipakai.
            if (! $row['tercatat']) {
                $sheet->getStyle('A'.$rowNumber.':J'.$rowNumber)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('FFF7CC');
            }

            $rowNumber++;
        }

        $staffStart = $rowNumber + 2;
        $sheet->mergeCells('A'.$staffStart.':J'.$staffStart);
        $sheet->setCellValue('A'.$staffStart, 'STAF ASRAMA LENGKAP (GTK SATUAN KERJA + WALI KAMAR)');
        $sheet->getStyle('A'.$staffStart)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '005981']],
        ]);

        $staffHeader = $staffStart + 1;
        foreach (['NAMA', 'PERAN', 'KAMAR / LINGKUP', 'SUMBER DATA'] as $index => $header) {
            $cell = Coordinate::stringFromColumnIndex($index + 1).$staffHeader;
            $sheet->setCellValue($cell, $header);
            $this->styleHeaderCell($sheet, $cell);
        }

        $staffRow = $staffHeader + 1;
        foreach ($this->reader->staff() as $staff) {
            $sheet->fromArray([
                $staff['nama'],
                $staff['peran'],
                $staff['kamar'],
                $staff['sumber'],
            ], null, 'A'.$staffRow);
            $sheet->getStyle('A'.$staffRow.':D'.$staffRow)->applyFromArray([
                'font' => ['size' => 9],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            ]);
            $staffRow++;
        }

        foreach (['A' => 26, 'B' => 12, 'C' => 18, 'D' => 14, 'E' => 12, 'F' => 10, 'G' => 14, 'H' => 22, 'I' => 46, 'J' => 24] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $spreadsheet->setActiveSheetIndex(0);
    }

    /**
     * Sheet penempatan tetap jadi lembar pertama; sheet ini hanya referensi.
     */
    private function writeStaffSheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('STAF ASRAMA');
        $sheet->fromArray(['NAMA', 'PERAN', 'KAMAR / LINGKUP', 'SUMBER DATA'], null, 'A1');
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '005981']],
        ]);

        $rowNumber = 2;
        foreach ($this->reader->staff() as $staff) {
            $sheet->fromArray([$staff['nama'], $staff['peran'], $staff['kamar'], $staff['sumber']], null, 'A'.$rowNumber);
            $rowNumber++;
        }

        foreach (['A' => 30, 'B' => 20, 'C' => 46, 'D' => 14] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->freezePane('A2');

        $spreadsheet->setActiveSheetIndex(0);
    }

    private function styleHeaderCell(Worksheet $sheet, string $cell): void
    {
        $sheet->getStyle($cell)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '005981']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
    }

    private function addRoomDropdown(Worksheet $sheet, int $firstRow, int $lastRow, int $referenceLastRow): void
    {
        for ($row = $firstRow; $row <= $lastRow; $row++) {
            $validation = new DataValidation;
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setErrorStyle(DataValidation::STYLE_INFORMATION);
            $validation->setAllowBlank(true);
            $validation->setShowDropDown(true);
            $validation->setShowErrorMessage(true);
            $validation->setErrorTitle('Kamar tidak dikenal');
            $validation->setError('Pilih kode kamar dari daftar. Daftar kamar ada di sheet PILIHAN_KAMAR.');
            $validation->setFormula1('PILIHAN_KAMAR!$A$2:$A$'.$referenceLastRow);

            $sheet->getCell('H'.$row)->setDataValidation(clone $validation);
        }
    }
}
