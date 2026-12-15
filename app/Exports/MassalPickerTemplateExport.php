<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Template impor penjemput untuk kepulangan masal (.xlsx).
 *
 * Kolom: Nama Santri | Kelas / Kamar | Nama Wali / Penjemput | No Hp | Hubungan Kerabat.
 * Sheet "Referensi" memuat daftar santri terpilih agar pengisi tidak menebak nama.
 */
class MassalPickerTemplateExport
{
    private const NAVY = '1E3A5F';

    private const HEADER_BG = 'DBEAFE';

    /**
     * @param  Collection<int, array{name: string, class: string, room: string}>  $residents
     */
    public function __construct(
        private readonly Collection $residents,
        private readonly string $dormitoryName,
    ) {}

    public function download(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'picker-template-').'.xlsx';
        (new Xlsx($this->build()))->save($path);

        $filename = 'template-import-penjemput-masal-'.str($this->dormitoryName)->slug().'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function build(): Spreadsheet
    {
        $book = new Spreadsheet();

        // ── Sheet 1: data ──
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Penjemput');

        $notes = [
            'Pastikan nama yang tercantum merupakan mahram dari ananda, dan yang menjemput ananda saat kepulangan',
        ];
        $sheet->setCellValue('A1', $notes[0]);
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->getFont()->setItalic(true)->setBold(true)->getColor()->setRGB('B45309');
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
        $sheet->getStyle('A1')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $headers = ['Nama Santri', 'Kelas / Kamar', 'Nama Wali / Penjemput', 'No Hp', 'Hubungan Kerabat'];
        $sheet->fromArray($headers, null, 'A2');
        $sheet->getStyle('A2:E2')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A2:E2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::NAVY);
        $sheet->getStyle('A2:E2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Contoh baris (nama kooperatif agar mudah diganti).
        $sheet->fromArray(['Nama Santri (sesuai data)', '10/22', 'Nama Ayah / Paman (mahram)', '0812xxxx', 'Ayah'], null, 'A3');

        $widths = ['A' => 32, 'B' => 14, 'C' => 32, 'D' => 16, 'E' => 20];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->freezePane('A3');

        // ── Sheet 2: referensi santri ──
        $ref = $book->createSheet()->setTitle('Referensi Santri');
        $ref->fromArray(['Nama Santri', 'Kelas / Kamar', 'Kamar'], null, 'A1');
        $ref->getStyle('A1:C1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $ref->getStyle('A1:C1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::NAVY);

        $r = 2;
        foreach ($this->residents as $resident) {
            $ref->setCellValueExplicit('A'.$r, $resident['name'], DataType::TYPE_STRING);
            $kelas = $resident['class'] && $resident['class'] !== '-' ? $resident['class'] : '—';
            $ref->setCellValueExplicit('B'.$r, $kelas.'/'.($resident['room'] ?: '—'), DataType::TYPE_STRING);
            $ref->setCellValueExplicit('C'.$r, $resident['room'] ?: '—', DataType::TYPE_STRING);
            $r++;
        }
        $ref->getColumnDimension('A')->setWidth(34);
        $ref->getColumnDimension('B')->setWidth(18);
        $ref->getColumnDimension('C')->setWidth(18);

        return $book;
    }
}
