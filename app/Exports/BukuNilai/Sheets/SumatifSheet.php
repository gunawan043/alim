<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use App\Support\HaditsSubject;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Nilai Sumatif" — mengikuti wizard3.blade.php (#sumatif-table).
 *
 * Header dua baris:
 *   # · NIS · Nama Siswa · [Jumlah Hafalan] · Sumatif Harian (span) · RS ·
 *   N. Murni STS · STS [komponen… + Nilai] · N. Murni SAS · SAS [komponen…] ·
 *   RSA · NR Murni · Raport STS · NR Final · Ket.
 *
 * Angka dibaca dari nilai tersimpan (sudah dihitung SumatifHarianService),
 * kecuali S6 yang di UI menampilkan nr_final Formatif bila kosong.
 */
class SumatifSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    private int $identityCols = 3;

    /** @var list<array{id: string, label: string}> */
    private array $columns = [];

    /** @var list<array{id: string, label: string}> */
    private array $stsColumns = [];

    /** @var list<array{id: string, label: string}> */
    private array $sasColumns = [];

    private bool $isHadits = false;

    private int $colJumlahHafalan = -1;

    private int $colShStart = 0;

    private int $colRs = 0;

    private int $colStsMurni = 0;

    private int $colStsStart = 0;

    private int $colSasMurni = 0;

    private int $colSasStart = 0;

    private int $colRsa = 0;

    private int $colNrMurni = 0;

    private int $colRaportSts = 0;

    private int $colNrFinal = 0;

    private int $colKet = 0;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->columns = array_values($data['columns'] ?? []);
        $this->stsColumns = array_values($data['stsColumns'] ?? []);
        $this->sasColumns = array_values($data['sasColumns'] ?? []);
        $this->isHadits = (bool) ($data['isHadits'] ?? false);

        $this->layout();

        $this->infoMid = intdiv($this->totalColumns, 2);
        $this->headerEndRow = 8;
        $this->dataStartRow = 9;
        $this->freezeColumns = 3;
        $this->textColumns = [1];

        if ($this->isHadits) {
            $this->textColumns[] = $this->colJumlahHafalan;
        }
    }

    public function title(): string
    {
        return 'Nilai Sumatif';
    }

    /**
     * Hitung posisi setiap kolom sekali saja.
     */
    private function layout(): void
    {
        $c = $this->identityCols;

        if ($this->isHadits) {
            $this->colJumlahHafalan = $c++;
        }

        $this->colShStart = $c;
        $c += count($this->columns);

        $this->colRs = $c++;
        $this->colStsMurni = $c++;
        $this->colStsStart = $c;
        $c += $this->stsColumns === [] ? 1 : count($this->stsColumns) + 1;

        $this->colSasMurni = $c++;
        $this->colSasStart = $c;
        $c += $this->sasColumns === [] ? 1 : count($this->sasColumns) + 1;

        $this->colRsa = $c++;
        $this->colNrMurni = $c++;
        $this->colRaportSts = $c++;
        $this->colNrFinal = $c++;
        $this->colKet = $c++;

        $this->totalColumns = $c;
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'NILAI SUMATIF — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        $group = $this->blankRow();
        $sub = $this->blankRow();

        $group[0] = '#';
        $group[1] = 'NIS';
        $group[2] = 'Nama Siswa';

        if ($this->isHadits) {
            $group[$this->colJumlahHafalan] = 'Jumlah Hafalan';
        }

        $group[$this->colShStart] = 'Sumatif Harian';
        foreach ($this->columns as $i => $col) {
            $sub[$this->colShStart + $i] = (string) ($col['label'] ?? '');
        }

        $group[$this->colRs] = 'RS';
        $group[$this->colStsMurni] = 'N. Murni STS';

        $stsLabel = 'STS ('.$this->weight('nr_final_weight_sts', 25).'%)';
        if ($this->stsColumns === []) {
            $group[$this->colStsStart] = $stsLabel;
        } else {
            $group[$this->colStsStart] = $stsLabel;
            foreach ($this->stsColumns as $i => $col) {
                $sub[$this->colStsStart + $i] = (string) ($col['label'] ?? '');
            }
            $sub[$this->colStsStart + count($this->stsColumns)] = 'Nilai';
        }

        $group[$this->colSasMurni] = 'N. Murni SAS';

        $sasLabel = 'SAS ('.$this->weight('nr_final_weight_sas', 25).'%)';
        if ($this->sasColumns === []) {
            $group[$this->colSasStart] = $sasLabel;
        } else {
            $group[$this->colSasStart] = $sasLabel;
            foreach ($this->sasColumns as $i => $col) {
                $sub[$this->colSasStart + $i] = (string) ($col['label'] ?? '');
            }
            $sub[$this->colSasStart + count($this->sasColumns)] = 'Nilai';
        }

        $group[$this->colRsa] = 'RSA';
        $group[$this->colNrMurni] = 'NR Murni';
        $group[$this->colRaportSts] = 'Raport STS';
        $group[$this->colNrFinal] = 'NR Final';
        $group[$this->colKet] = 'Ket.';

        $rows[] = $group;
        $rows[] = $sub;

        $sumatifMap = $this->data['sumatifMap'] ?? collect();
        $shMap = $this->data['shMap'] ?? collect();
        $formatifMap = $this->data['formatifMap'] ?? collect();
        $stsComponentMap = $this->data['stsComponentMap'] ?? collect();
        $sasComponentMap = $this->data['sasComponentMap'] ?? collect();
        $rounding = $this->info['nilaiRounding'];

        foreach ($this->data['students'] as $i => $history) {
            $sid = $history->student_id;
            $n = $sumatifMap->get($sid);
            $row = $this->blankRow();

            $row[0] = $i + 1;
            $row[1] = (string) ($history->student?->nis ?? '');
            $row[2] = $history->student?->name ?? '';

            if ($this->isHadits) {
                $row[$this->colJumlahHafalan] = $n?->jumlah_hafalan !== null ? (string) $n->jumlah_hafalan : '';
            }

            $shVals = $shMap->get($sid) ?? [];

            foreach ($this->columns as $idx => $col) {
                $colId = (string) ($col['id'] ?? '');

                // S6 di UI menampilkan NR Final Formatif bila kolomnya kosong.
                if ($colId === 's6' && ($shVals[$colId] ?? null) === null) {
                    $row[$this->colShStart + $idx] = $this->num($formatifMap->get($sid)?->nr_final, $rounding);
                    continue;
                }

                $row[$this->colShStart + $idx] = $this->num($shVals[$colId] ?? null, $rounding);
            }

            $row[$this->colRs] = $this->num($n?->rs, $rounding);
            $row[$this->colStsMurni] = $this->num($n?->sts_murni, $rounding);

            if ($this->stsColumns === []) {
                $row[$this->colStsStart] = $this->num($n?->sts, $rounding);
            } else {
                $vals = $stsComponentMap->get($sid) ?? [];
                foreach ($this->stsColumns as $idx => $col) {
                    $row[$this->colStsStart + $idx] = $this->num($vals[(string) ($col['id'] ?? '')] ?? null, $rounding);
                }
                $row[$this->colStsStart + count($this->stsColumns)] = $this->num($n?->sts, $rounding);
            }

            $row[$this->colSasMurni] = $this->num($n?->sas_murni, $rounding);

            if ($this->sasColumns === []) {
                $row[$this->colSasStart] = $this->num($n?->sas, $rounding);
            } else {
                $vals = $sasComponentMap->get($sid) ?? [];
                foreach ($this->sasColumns as $idx => $col) {
                    $row[$this->colSasStart + $idx] = $this->num($vals[(string) ($col['id'] ?? '')] ?? null, $rounding);
                }
                $row[$this->colSasStart + count($this->sasColumns)] = $this->num($n?->sas, $rounding);
            }

            $row[$this->colRsa] = $this->num($n?->rsa, $rounding);
            $row[$this->colNrMurni] = $this->num($n?->nr_murni, $rounding);
            $row[$this->colRaportSts] = $this->num($n?->raport_sts, $rounding);
            $row[$this->colNrFinal] = $this->num($n?->nr_final, $rounding);
            $row[$this->colKet] = (string) ($n?->ket ?? '');

            $rows[] = $row;
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 5, 'B' => 15, 'C' => 30];

        for ($i = 3; $i < $this->totalColumns; $i++) {
            $widths[$this->letter($i)] = $i === $this->colKet ? 22 : 9;
        }

        if ($this->isHadits) {
            $widths[$this->letter($this->colJumlahHafalan)] = 14;
        }

        return $widths;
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
        // Kolom tunggal: merge vertikal dua baris header.
        $single = [0, 1, 2, $this->colRs, $this->colStsMurni, $this->colSasMurni,
            $this->colRsa, $this->colNrMurni, $this->colRaportSts, $this->colNrFinal, $this->colKet];

        if ($this->isHadits) {
            $single[] = $this->colJumlahHafalan;
        }

        foreach ($single as $col) {
            $this->verticalHeader($sheet, $col, self::FILL_IDENTITY);
        }

        // Grup Sumatif Harian
        $shEnd = $this->colShStart + max(0, count($this->columns) - 1);
        $this->groupHeader($sheet, $this->colShStart, $shEnd, self::FILL_UMUM);

        // STS / SAS
        if ($this->stsColumns === []) {
            $this->verticalHeader($sheet, $this->colStsStart, self::FILL_WARNING);
        } else {
            $this->groupHeader($sheet, $this->colStsStart, $this->colStsStart + count($this->stsColumns), self::FILL_WARNING);
        }

        if ($this->sasColumns === []) {
            $this->verticalHeader($sheet, $this->colSasStart, self::FILL_INFO);
        } else {
            $this->groupHeader($sheet, $this->colSasStart, $this->colSasStart + count($this->sasColumns), self::FILL_INFO);
        }

        $this->fillRange($sheet, $this->colNrFinal, $this->colNrFinal, $this->headerStartRow, $this->headerEndRow, self::FILL_OK);
    }

    private function weight(string $field, float $default): string
    {
        $book = $this->data['book']['adminBook'] ?? null;
        $value = (float) ($book?->{$field} ?? $default);

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function num(mixed $value, $rounding): float|int|string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $rounded = \App\Support\NilaiRounding::round((float) $value, $rounding, 2);

        return $rounded === null ? '' : (float) $rounded;
    }
}
