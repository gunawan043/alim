<?php

namespace App\Exports;

use App\Services\ArabicName\ArabicNameResolver;
use App\Support\AcademicNilai;
use App\Support\NilaiRounding;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Leger Excel — kolom mengikuti UI Leger:
 *  - STS : No, NIS, Nama, Nama Arab, mapel (1 kolom), Jumlah, Rata-rata, Peringkat, Predikat, S/I/A
 *  - SAS : + Pembiasaan Pagi, Tahfidz, mapel (N + Jumlah B×N), Jumlah, Jumlah B×N, Rata-rata, dst.
 *
 * Filter sumber (semua/pondok/dinas) sudah diterapkan pada subjectMap oleh controller,
 * jadi file yang diunduh hanya memuat mapel yang sedang difilter.
 */
class LegerExport implements FromArray, WithColumnWidths, WithEvents
{
    private array $data;

    private bool $isSas;

    private Collection $subjects;

    private int $subjectCols;

    private int $agamaCount;

    private int $umumCount;

    private int $totalColumns;

    private int $infoMid;

    private int $headerStartRow = 7;

    private int $headerRowCount;

    private int $headerEndRow;

    private int $dataStartRow;

    private ?int $extraStart = null;

    private int $subjectStart;

    private int $jumlahCol;

    private ?int $jumlahBnCol = null;

    private int $avgCol;

    private int $rankCol;

    private int $predCol;

    private int $sCol;

    private int $iCol;

    private int $aCol;

    public function __construct(array $data)
    {
        $this->data = $data;
        $this->isSas = ($data['jenis'] ?? 'sts') === 'sas';
        $this->subjects = collect($data['subjectMap'] ?? [])->values();
        $this->subjectCols = $this->isSas ? 2 : 1;

        $this->agamaCount = $this->subjects
            ->filter(fn ($subject) => AcademicNilai::subjectGroup((string) $subject->name) <= 3)
            ->count();
        $this->umumCount = max(0, $this->subjects->count() - $this->agamaCount);

        $cursor = 4; // No, NIS, Nama, Nama Arab

        if ($this->isSas) {
            $this->extraStart = $cursor;
            $cursor += 6; // Doa, Hiwar, Conversation, Juz, Jml Juz, Halaqoh
        }

        $this->subjectStart = $cursor;
        $cursor += $this->subjects->count() * $this->subjectCols;

        $this->jumlahCol = $cursor++;
        if ($this->isSas) {
            $this->jumlahBnCol = $cursor++;
        }
        $this->avgCol = $cursor++;
        $this->rankCol = $cursor++;
        $this->predCol = $cursor++;
        $this->sCol = $cursor++;
        $this->iCol = $cursor++;
        $this->aCol = $cursor++;

        $this->totalColumns = $cursor;
        $this->infoMid = intdiv($this->totalColumns, 2);

        $this->headerRowCount = $this->isSas ? 5 : 3;
        $this->headerEndRow = $this->headerStartRow + $this->headerRowCount - 1;
        $this->dataStartRow = $this->headerEndRow + 1;
    }

    public function array(): array
    {
        $rows = [];

        $studyGroup = $this->data['studyGroup'];
        $selectedAy = $this->data['selectedAy'] ?? null;
        $selectedSem = $this->data['selectedSem'] ?? '';
        $jenis = strtoupper($this->data['jenis'] ?? 'STS');
        $sumberLabel = $this->sumberLabel();
        $waliKelas = $studyGroup->homeroomTeacher?->name ?? '—';
        $schoolName = $studyGroup->school?->name ?? '—';
        $jumlahSantri = collect($this->data['students'] ?? [])->count();

        $rows[] = $this->padRow([
            'LEGER NILAI '.$jenis.' — '.$studyGroup->name,
        ]);
        $rows[] = $this->infoRow('Sekolah:', $schoolName, 'Rombel:', $studyGroup->name);
        $rows[] = $this->infoRow('Wali Kelas:', $waliKelas, 'TA:', $selectedAy?->name ?? '—');
        $rows[] = $this->infoRow('Semester:', ucfirst((string) $selectedSem), 'Sumber:', $sumberLabel);
        $rows[] = $this->infoRow('Jumlah Santri:', $jumlahSantri, 'Diunduh:', now()->format('d/m/Y H:i'));
        $rows[] = $this->blankRow();

        $groupRow = $this->blankRow();
        $subjectRow = $this->blankRow();
        $subheadRow = $this->blankRow();
        $kktpRow = $this->blankRow();
        $bobotRow = $this->blankRow();

        // Identitas
        $groupRow[0] = 'No';
        $groupRow[1] = 'NIS';
        $groupRow[2] = 'Nama Santri';
        $groupRow[3] = 'Nama Arab';

        // Grup Pembiasaan Pagi + Tahfidz (SAS)
        if ($this->isSas && $this->extraStart !== null) {
            $groupRow[$this->extraStart] = 'PEMBIASAAN PAGI';
            $groupRow[$this->extraStart + 3] = 'TAHFIDZ';

            $subjectRow[$this->extraStart] = "Do'a";
            $subjectRow[$this->extraStart + 1] = 'Hiwar';
            $subjectRow[$this->extraStart + 2] = 'Conversation';
            $subjectRow[$this->extraStart + 3] = 'Juz';
            $subjectRow[$this->extraStart + 4] = 'Jml Juz';
            $subjectRow[$this->extraStart + 5] = 'Halaqoh';
        }

        // Grup Agama / Umum
        $cursor = $this->subjectStart;
        if ($this->agamaCount > 0) {
            $groupRow[$cursor] = 'AGAMA';
            $cursor += $this->agamaCount * $this->subjectCols;
        }
        if ($this->umumCount > 0) {
            $groupRow[$cursor] = 'UMUM';
        }

        // Nama mapel + subheader N/Jumlah
        foreach ($this->subjects as $i => $subject) {
            $col = $this->subjectStart + ($i * $this->subjectCols);
            $subjectRow[$col] = $subject->name;

            if ($this->isSas) {
                $subheadRow[$col] = 'N';
                $subheadRow[$col + 1] = 'Jumlah';
            }
        }

        // Agregat
        $groupRow[$this->jumlahCol] = 'Jumlah';
        if ($this->isSas && $this->jumlahBnCol !== null) {
            $groupRow[$this->jumlahBnCol] = 'Jumlah B×N';
        }
        $groupRow[$this->avgCol] = 'Rata-rata';
        $groupRow[$this->rankCol] = 'Peringkat';
        $groupRow[$this->predCol] = 'Predikat';

        // Presensi
        $groupRow[$this->sCol] = 'PRESENSI';
        $subjectRow[$this->sCol] = 'S';
        $subjectRow[$this->iCol] = 'I';
        $subjectRow[$this->aCol] = 'A';

        // KKTP + Bobot
        $bookMap = $this->data['bookMap'] ?? [];
        $kktpLevelMap = $this->data['kktpLevelMap'] ?? [];
        $bobotMap = $this->data['bobotMap'] ?? [];

        $kktpRow[0] = 'KKTP';
        if ($this->isSas) {
            $bobotRow[0] = 'Bobot';
        }

        foreach ($this->subjects as $i => $subject) {
            $book = $bookMap[$subject->id] ?? null;
            $kktp = $kktpLevelMap[$subject->id] ?? null;
            $kkm = $kktp?->kkm_score ?? $book?->kktp?->kkm_score;
            $col = $this->subjectStart + ($i * $this->subjectCols);

            $kktpRow[$col] = $kkm !== null ? (float) $kkm : '';

            if ($this->isSas) {
                $bobotRow[$col] = (float) ($bobotMap[$subject->id] ?? 0);
            }
        }

        $rows[] = $groupRow;
        $rows[] = $subjectRow;
        if ($this->isSas) {
            $rows[] = $subheadRow;
        }
        $rows[] = $kktpRow;
        if ($this->isSas) {
            $rows[] = $bobotRow;
        }

        // Data santri
        $students = collect($this->data['students'] ?? []);
        $nilaiResolved = $this->data['nilaiResolved'] ?? [];
        $legerAggMap = $this->data['legerAggMap'] ?? [];
        $legerJumlahMap = $this->data['legerJumlahMap'] ?? [];
        $rankMap = $this->data['rankMap'] ?? [];
        $presensiMap = $this->data['presensiMap'] ?? [];
        $jumlahJuzMap = $this->data['jumlahJuzMap'] ?? [];
        $pembiasaanMap = $this->data['pembiasaanMap'] ?? [];
        $tahfidzJuzMap = $this->data['tahfidzJuzMap'] ?? [];
        $halaqohMap = $this->data['halaqohMap'] ?? [];
        $decimals = (int) ($this->data['nilaiDecimals'] ?? 1);

        foreach ($students as $idx => $history) {
            $student = $history->student;
            $sid = $history->student_id;
            $row = $this->blankRow();

            $row[0] = $idx + 1;
            $row[1] = $student->nis ?? '';
            $row[2] = $student->name ?? '';
            $row[3] = $this->arabicName($student);

            if ($this->isSas && $this->extraStart !== null) {
                $pemb = $pembiasaanMap[$sid] ?? null;
                $tahfidz = $tahfidzJuzMap[$sid] ?? null;
                $halaqoh = $halaqohMap[$sid] ?? null;

                $row[$this->extraStart] = $pemb?->skor_doa;
                $row[$this->extraStart + 1] = $pemb?->skor_hiwar;
                $row[$this->extraStart + 2] = $pemb?->skor_conversation;
                $row[$this->extraStart + 3] = $tahfidz?->juz_number;
                $row[$this->extraStart + 4] = $jumlahJuzMap[$sid] ?? 0;
                $row[$this->extraStart + 5] = $halaqoh?->name;
            }

            $plainSum = 0.0;
            $count = 0;

            foreach ($this->subjects as $i => $subject) {
                $book = $bookMap[$subject->id] ?? null;
                $val = $book ? ($nilaiResolved[$sid][$book->id] ?? null) : null;
                $col = $this->subjectStart + ($i * $this->subjectCols);

                if ($val !== null) {
                    $plainSum += (float) $val;
                    $count++;
                }

                if ($this->isSas) {
                    $row[$col] = $val;
                    $bobot = (float) ($bobotMap[$subject->id] ?? 0);
                    $row[$col + 1] = $val !== null
                        ? NilaiRounding::round($bobot * (float) $val, NilaiRounding::DECIMAL, $decimals)
                        : '';
                } else {
                    $row[$col] = $val;
                }
            }

            $row[$this->jumlahCol] = $count > 0
                ? NilaiRounding::round($plainSum, NilaiRounding::DECIMAL, $decimals)
                : '';

            if ($this->isSas && $this->jumlahBnCol !== null) {
                $row[$this->jumlahBnCol] = $legerJumlahMap[$sid] ?? '';
            }

            $avg = $legerAggMap[$sid] ?? null;
            $row[$this->avgCol] = $avg ?? '';
            $row[$this->rankCol] = $rankMap[$sid] ?? '';
            $row[$this->predCol] = $avg !== null ? AcademicNilai::predikat((float) $avg) : '';

            $pres = $presensiMap[$sid] ?? null;
            $row[$this->sCol] = $pres['s'] ?? '';
            $row[$this->iCol] = $pres['i'] ?? '';
            $row[$this->aCol] = $pres['a'] ?? '';

            $rows[] = $row;
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        $widths = [
            'A' => 5,
            'B' => 15,
            'C' => 30,
            'D' => 28,
        ];

        if ($this->isSas && $this->extraStart !== null) {
            $widths[$this->letter($this->extraStart)] = 9;
            $widths[$this->letter($this->extraStart + 1)] = 9;
            $widths[$this->letter($this->extraStart + 2)] = 12;
            $widths[$this->letter($this->extraStart + 3)] = 7;
            $widths[$this->letter($this->extraStart + 4)] = 8;
            $widths[$this->letter($this->extraStart + 5)] = 14;
        }

        foreach ($this->subjects as $i => $subject) {
            $col = $this->subjectStart + ($i * $this->subjectCols);
            if ($this->isSas) {
                $widths[$this->letter($col)] = 8;
                $widths[$this->letter($col + 1)] = 10;
            } else {
                $widths[$this->letter($col)] = 11;
            }
        }

        $widths[$this->letter($this->jumlahCol)] = 10;
        if ($this->isSas && $this->jumlahBnCol !== null) {
            $widths[$this->letter($this->jumlahBnCol)] = 12;
        }
        $widths[$this->letter($this->avgCol)] = 10;
        $widths[$this->letter($this->rankCol)] = 9;
        $widths[$this->letter($this->predCol)] = 18;
        $widths[$this->letter($this->sCol)] = 6;
        $widths[$this->letter($this->iCol)] = 6;
        $widths[$this->letter($this->aCol)] = 6;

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

    private function styleSheet(Worksheet $sheet): void
    {
        $lastCol = $this->letter($this->totalColumns - 1);

        // Font utama file: Cambria 11.
        $sheet->getParent()?->getDefaultStyle()->getFont()->setName('Cambria')->setSize(11);

        // Judul
        $this->merge($sheet, 0, $this->totalColumns - 1, 1, 1);
        $sheet->getStyle('A1:'.$lastCol.'1')->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);

        // Info ringkas 4 baris: label + nilai, dua pasang per baris.
        // Border dipasang SEBELUM merge agar garis tabel ikut terbawa.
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
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
        ]);

        $label2Start = $this->letter($this->infoMid + 1);
        $label2End = $this->letter($this->infoMid + 2);
        $sheet->getStyle($label2Start.'2:'.$label2End.'5')->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
        ]);

        // Terapkan ulang setelah fill: merged cell bisa kehilangan border.
        $sheet->getStyle('A2:'.$lastCol.'5')->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        $sheet->getRowDimension(6)->setRowHeight(8);

        // Header block
        $headerRange = 'A'.$this->headerStartRow.':'.$lastCol.$this->headerEndRow;
        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['name' => 'Cambria', 'bold' => true, 'size' => 11],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '999999']]],
        ]);

        $groupRow = $this->headerStartRow;
        $subjectRow = $this->headerStartRow + 1;
        $subheadRow = $this->isSas ? $this->headerStartRow + 2 : null;
        $kktpRow = $this->isSas ? $this->headerStartRow + 3 : $this->headerStartRow + 2;
        $bobotRow = $this->isSas ? $this->headerStartRow + 4 : null;

        // Identitas: label di baris atas, lalu label KKTP/Bobot di A:D
        $identityEnd = $this->isSas ? $subheadRow : $subjectRow;
        foreach ([0, 1, 2, 3] as $col) {
            $this->merge($sheet, $col, $col, $groupRow, $identityEnd);
            $sheet->getStyle($this->letter($col).$groupRow)
                ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        }
        $this->merge($sheet, 0, 3, $kktpRow, $kktpRow);
        if ($bobotRow !== null) {
            $this->merge($sheet, 0, 3, $bobotRow, $bobotRow);
        }

        // Warna grup
        if ($this->isSas && $this->extraStart !== null) {
            $this->merge($sheet, $this->extraStart, $this->extraStart + 2, $groupRow, $groupRow);
            $this->merge($sheet, $this->extraStart + 3, $this->extraStart + 5, $groupRow, $groupRow);
            $this->fillRange($sheet, $this->extraStart, $this->extraStart + 2, $groupRow, $groupRow, 'FFF2CC');
            $this->fillRange($sheet, $this->extraStart + 3, $this->extraStart + 5, $groupRow, $groupRow, 'E4DFEC');

            // Label Pembiasaan/Tahfidz merge vertikal
            for ($i = 0; $i < 6; $i++) {
                $this->merge($sheet, $this->extraStart + $i, $this->extraStart + $i, $subjectRow, $this->headerEndRow);
            }
        }

        $cursor = $this->subjectStart;
        if ($this->agamaCount > 0) {
            $end = $cursor + ($this->agamaCount * $this->subjectCols) - 1;
            $this->merge($sheet, $cursor, $end, $groupRow, $groupRow);
            $this->fillRange($sheet, $cursor, $end, $groupRow, $groupRow, 'D9EAD3');
            $cursor = $end + 1;
        }
        if ($this->umumCount > 0) {
            $end = $cursor + ($this->umumCount * $this->subjectCols) - 1;
            $this->merge($sheet, $cursor, $end, $groupRow, $groupRow);
            $this->fillRange($sheet, $cursor, $end, $groupRow, $groupRow, 'CFE2F3');
        }

        // Nama mapel merge horizontal + KKTP/Bobot merge horizontal
        foreach ($this->subjects as $i => $subject) {
            $col = $this->subjectStart + ($i * $this->subjectCols);
            if ($this->isSas) {
                $this->merge($sheet, $col, $col + 1, $subjectRow, $subjectRow);
                $this->merge($sheet, $col, $col + 1, $kktpRow, $kktpRow);
                if ($bobotRow !== null) {
                    $this->merge($sheet, $col, $col + 1, $bobotRow, $bobotRow);
                }
            }
        }

        // Subheader N/Jumlah
        if ($this->isSas && $subheadRow !== null) {
            $sheet->getStyle('A'.$subheadRow.':'.$lastCol.$subheadRow)->applyFromArray([
                'font' => ['name' => 'Cambria', 'italic' => true, 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FAFAFA']],
            ]);
        }

        // KKTP & Bobot (label di A:D + nilai di kolom mapel)
        $this->fillRange($sheet, 0, 3, $kktpRow, $kktpRow, 'FFF2CC');
        $subjectEnd = $this->subjectStart + ($this->subjects->count() * $this->subjectCols) - 1;
        if ($subjectEnd >= $this->subjectStart) {
            $this->fillRange($sheet, $this->subjectStart, $subjectEnd, $kktpRow, $kktpRow, 'FFF2CC');
        }
        if ($bobotRow !== null) {
            $this->fillRange($sheet, 0, 3, $bobotRow, $bobotRow, 'E2EFDA');
            if ($subjectEnd >= $this->subjectStart) {
                $this->fillRange($sheet, $this->subjectStart, $subjectEnd, $bobotRow, $bobotRow, 'E2EFDA');
            }
        }

        // Agregat (merge vertikal)
        $aggregateCols = [$this->jumlahCol];
        if ($this->jumlahBnCol !== null) {
            $aggregateCols[] = $this->jumlahBnCol;
        }
        $aggregateCols = array_merge($aggregateCols, [$this->avgCol, $this->rankCol, $this->predCol]);
        foreach ($aggregateCols as $col) {
            $this->merge($sheet, $col, $col, $groupRow, $this->headerEndRow);
            $sheet->getStyle($this->letter($col).$groupRow)
                ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        }

        // Presensi
        $this->merge($sheet, $this->sCol, $this->aCol, $groupRow, $groupRow);
        $this->fillRange($sheet, $this->sCol, $this->aCol, $groupRow, $groupRow, 'FCE4D6');
        foreach ([$this->sCol, $this->iCol, $this->aCol] as $col) {
            $this->merge($sheet, $col, $col, $subjectRow, $this->headerEndRow);
            $sheet->getStyle($this->letter($col).$subjectRow)
                ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FCE4D6');
        }

        // Data rows
        $lastRow = $sheet->getHighestRow();
        if ($lastRow >= $this->dataStartRow) {
            $dataRange = 'A'.$this->dataStartRow.':'.$lastCol.$lastRow;
            $sheet->getStyle($dataRange)->applyFromArray([
                'font' => ['name' => 'Cambria', 'size' => 11],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $numericStart = $this->letter($this->subjectStart);
            $numericEnd = $this->letter($this->aCol);
            $sheet->getStyle($numericStart.$this->dataStartRow.':'.$numericEnd.$lastRow)
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle($numericStart.$this->dataStartRow.':'.$numericEnd.$lastRow)
                ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);

            $sheet->getStyle('B'.$this->dataStartRow.':B'.$lastRow)
                ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getStyle('D'.$this->dataStartRow.':D'.$lastRow)->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'font' => ['name' => 'Cambria', 'size' => 11],
            ]);
            $sheet->getStyle('A'.$this->dataStartRow.':C'.$lastRow)
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

            if ($this->isSas && $this->extraStart !== null) {
                $sheet->getStyle($this->letter($this->extraStart + 5).$this->dataStartRow.':'.$this->letter($this->extraStart + 5).$lastRow)
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }

            for ($r = $this->dataStartRow; $r <= $lastRow; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(22);
            }
        }

        // Header row heights
        foreach (range($this->headerStartRow, $this->headerEndRow) as $r) {
            $sheet->getRowDimension($r)->setRowHeight($r === $groupRow ? 28 : 24);
        }

        // KKTP/Bobot number format
        $sheet->getStyle('A'.$kktpRow.':'.$lastCol.$kktpRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
        if ($bobotRow !== null) {
            $sheet->getStyle('A'.$bobotRow.':'.$lastCol.$bobotRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_GENERAL);
        }

        // Freeze & print
        $sheet->freezePane('E'.$this->dataStartRow);
        $sheet->setShowGridLines(false);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($this->headerStartRow, $this->headerEndRow);
    }

    private function arabicName($student): string
    {
        if (! $student) {
            return '';
        }

        if (filled($student->name_ar ?? null)) {
            return (string) $student->name_ar;
        }

        return (string) (app(ArabicNameResolver::class)->studentName($student) ?? '');
    }

    private function sumberLabel(): string
    {
        return match ($this->data['sumber'] ?? 'semua') {
            'pondok' => 'Mapel Pondok',
            'dinas' => 'Mapel Dinas',
            default => 'Semua Mapel',
        };
    }

    private function blankRow(): array
    {
        return array_fill(0, $this->totalColumns, null);
    }

    private function infoRow(string $label1, mixed $value1, string $label2, mixed $value2): array
    {
        $row = $this->blankRow();
        $mid = $this->infoMid;

        $row[0] = $label1;
        $row[2] = $value1;
        $row[$mid + 1] = $label2;
        $row[$mid + 3] = $value2;

        return $row;
    }

    private function padRow(array $row): array
    {
        return array_pad($row, $this->totalColumns, null);
    }

    private function letter(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index + 1);
    }

    private function merge(Worksheet $sheet, int $startCol, int $endCol, int $startRow, int $endRow): void
    {
        if ($startCol === $endCol && $startRow === $endRow) {
            return;
        }

        $sheet->mergeCells(
            $this->letter($startCol).$startRow.':'.$this->letter($endCol).$endRow
        );
    }

    private function fillRange(Worksheet $sheet, int $startCol, int $endCol, int $startRow, int $endRow, string $rgb): void
    {
        $sheet->getStyle(
            $this->letter($startCol).$startRow.':'.$this->letter($endCol).$endRow
        )->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
    }
}
