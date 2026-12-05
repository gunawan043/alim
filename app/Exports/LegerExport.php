<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use App\Support\AcademicNilai;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LegerExport implements Export, FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    protected array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function collection(): Collection
    {
        $rows = collect();
        // KKTP row
        $kkmRow = collect(['KKTP']);
        foreach ($this->data['subjectMap'] as $subject) {
            $book = $this->data['bookMap'][$subject->id] ?? null;
            $kkmRow->push($book?->kktp?->kkm_score ?? '—');
        }
        $kkmRow->push('')->push('')->push('')->push('')->push('')->push('')->push('')->push('');
        $rows->push(['type' => 'kkm', 'data' => $kkmRow]);

        // Student rows
        foreach ($this->data['students'] as $idx => $history) {
            $student = $history->student;
            $sid = $history->student_id;
            $avgVal = $this->data['legerAggMap'][$sid] ?? null;
            $rankVal = $this->data['rankMap'][$sid] ?? null;
            $pres = $this->data['presensiMap'][$sid] ?? null;
            $jumlah = 0;
            $count = 0;

            $row = collect();
            $row->push($idx + 1);
            $row->push($student->nis ?? '-');
            $row->push($student->name);

            foreach ($this->data['subjectMap'] as $subject) {
                $book = $this->data['bookMap'][$subject->id] ?? null;
                $val = $book ? ($this->data['nilaiResolved'][$sid][$book->id] ?? null) : null;

                // Fallback kompatibilitas: bila resolved belum ada, gunakan STS.
                if ($val === null && $book) {
                    $n = $this->data['nilaiMap'][$sid][$book->id] ?? null;
                    $val = ($n && $n->sts !== null) ? (float) $n->sts : null;
                }

                if ($val !== null) {
                    $row->push($val);
                    $jumlah += $val;
                    $count++;
                } else {
                    $row->push('—');
                }
            }

            $row->push($this->data['jumlahJuzMap'][$sid] ?? 0);
            $row->push($this->data['legerJumlahMap'][$sid] ?? ($count > 0 ? round($jumlah, 1) : '—'));
            $row->push($avgVal !== null ? round($avgVal, 1) : '—');
            $row->push($rankVal ?? '—');
            $row->push($this->predikatText($avgVal));
            $row->push($pres['s'] ?? '—');
            $row->push($pres['i'] ?? '—');
            $row->push($pres['a'] ?? '—');

            $rows->push(['type' => 'student', 'data' => $row]);
        }

        return $rows;
    }

    public function headings(): array
    {
        $headers = ['No', 'NIS', 'Nama Santri'];
        foreach ($this->data['subjectMap'] as $subject) {
            $headers[] = $subject->code ?? Str::limit($subject->name, 10);
        }
        $headers = array_merge($headers, ['Jml Juz', 'Jumlah', 'Rata-rata', 'Rank', 'Predikat', 'S', 'I', 'A']);

        return $headers;
    }

    public function map($row): array
    {
        return $row['data']->toArray();
    }

    public function styles(Worksheet $sheet): ?array
    {
        $totalCols = 3 + $this->data['subjectMap']->count() + 8; // No + NIS + Nama + mapel + juz + agg + pres
        $colLetter = $sheet->getHighestColumn();
        $lastRow = $sheet->getHighestRow();

        // Header row
        $sheet->mergeCells("A1:{$colLetter}1");
        $sheet->setCellValue('A1', 'LEGER NILAI STS — '.strtoupper($this->data['studyGroup']->name).' — TA '.($this->data['selectedAy']?->name ?? '').' SEMESTER '.strtoupper($this->data['selectedSem']));
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->mergeCells("A2:{$colLetter}2");
        $sheet->setCellValue('A2', 'Dicetak: '.now()->translatedFormat('d F Y, H:i'));
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '666666']],
        ]);

        // Header baris 3
        $headerRow = 3;
        $sheet->getStyle("A{$headerRow}:{$colLetter}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'e0e0e0']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'border' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->fromArray($this->headings(), null, "A{$headerRow}");

        // KKTP row
        $kkmRowIdx = $headerRow + 1;
        $kkmData = $this->collection()->first()['data']->toArray();
        $sheet->fromArray([$kkmData], null, "A{$kkmRowIdx}");
        $sheet->getStyle("A{$kkmRowIdx}:{$colLetter}{$kkmRowIdx}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'f0f0f0']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'border' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // Student rows
        $studentStart = $kkmRowIdx + 1;
        foreach ($this->collection()->skip(1) as $rIdx => $row) {
            $excelRow = $studentStart + $rIdx;
            $sheet->fromArray([$row['data']->toArray()], null, "A{$excelRow}");
            $sheet->getStyle("A{$excelRow}:C{$excelRow}")->applyFromArray([
                'border' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $sheet->getStyle("D{$excelRow}:{$colLetter}{$excelRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'border' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        }

        return [];
    }

    private function predikatText(?float $avg): string
    {
        return AcademicNilai::predikat($avg);
    }
}
