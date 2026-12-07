<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet per mapel — tab Mapel di halaman Leger.
 *
 * Buku umum (sts.blade.php #tab-mapel):
 *   # · NIS · Nama · SH… · RS · N. Murni STS · STS [komponen] · N. Murni SAS ·
 *   SAS [komponen] · RSA · NR Murni · Jujur…Keaktifan · NR Final ·
 *   [Jumlah Hafalan] · Jumlah · LKPD · Diskusi · Kuis · Antarteman · RATA-RATA
 *
 * Buku tahfidz (sts.blade.php, cabang $mapelIsTahfidz):
 *   # · NIS · Nama · NPT · Ziyadah · Rabt · Tikrar · STS · SAS · NR Final ·
 *   Jumlah · Keterangan
 */
class MapelSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    private string $sheetTitle;

    private bool $isTahfidz;

    private bool $isHadits;

    private int $totalCols = 3;

    private array $layout = [];

    public function __construct(array $data, array $info, string $sheetTitle)
    {
        $this->data = $data;
        $this->info = $info;
        $this->sheetTitle = $sheetTitle;
        $this->isTahfidz = (bool) ($data['isTahfidz'] ?? false);
        $this->isHadits = (bool) ($data['isHadits'] ?? false);

        $this->isTahfidz ? $this->layoutTahfidz() : $this->layoutUmum();

        $this->totalColumns = $this->totalCols;
        $this->infoMid = intdiv($this->totalCols, 2);
        $this->headerEndRow = 7;
        $this->dataStartRow = 8;
        $this->freezeColumns = 3;
        $this->textColumns = [1];

        if ($this->isHadits && isset($this->layout['hafalan'])) {
            $this->textColumns[] = $this->layout['hafalan'];
        }
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    private function layoutTahfidz(): void
    {
        $this->layout = [
            'npt' => 3, 'ziyadah' => 4, 'rabt' => 5, 'tikrar' => 6,
            'sts' => 7, 'sas' => 8, 'nr_final' => 9, 'jumlah' => 10, 'ket' => 11,
        ];
        $this->totalCols = 11;
    }

    private function layoutUmum(): void
    {
        $columns = array_values($this->data['columns'] ?? []);
        $stsColumns = array_values($this->data['stsColumns'] ?? []);
        $sasColumns = array_values($this->data['sasColumns'] ?? []);

        $c = 3;

        $this->layout['sh_start'] = $c;
        $this->layout['sh_count'] = count($columns);
        $c += count($columns);

        $this->layout['rs'] = $c++;
        $this->layout['sts_murni'] = $c++;

        $this->layout['sts_start'] = $c;
        $this->layout['sts_count'] = $stsColumns === [] ? 1 : count($stsColumns) + 1;
        $c += $this->layout['sts_count'];

        $this->layout['sas_murni'] = $c++;

        $this->layout['sas_start'] = $c;
        $this->layout['sas_count'] = $sasColumns === [] ? 1 : count($sasColumns) + 1;
        $c += $this->layout['sas_count'];

        $this->layout['rsa'] = $c++;
        $this->layout['nr_murni'] = $c++;

        $this->layout['penghargaan_start'] = $c;
        $c += 6;

        $this->layout['nr_final'] = $c++;

        if ($this->isHadits) {
            $this->layout['hafalan'] = $c++;
        }

        $this->layout['jumlah'] = $c++;

        $this->layout['formatif_start'] = $c;
        $c += 4;

        $this->layout['rata'] = $c++;

        $this->totalCols = $c;
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            mb_strtoupper('NILAI '.($this->info['subject'] ?? '')),
            $this->info['lines'],
        );

        $this->isTahfidz ? $this->tahfidzRows($rows) : $this->umumRows($rows);

        return $rows;
    }

    // ── Buku umum ──────────────────────────────────────────────────

    private function umumRows(array &$rows): void
    {
        $group = $this->blankRow();
        $sub = $this->blankRow();

        $group[0] = '#';
        $group[1] = 'NIS';
        $group[2] = 'Nama Santri';

        $group[$this->layout['sh_start']] = 'Asesmen Sumatif Harian';
        foreach (array_values($this->data['columns'] ?? []) as $i => $col) {
            $sub[$this->layout['sh_start'] + $i] = (string) ($col['label'] ?? '');
        }

        $group[$this->layout['rs']] = 'RS';
        $group[$this->layout['sts_murni']] = 'N. Murni STS';

        $stsColumns = array_values($this->data['stsColumns'] ?? []);
        if ($stsColumns === []) {
            $group[$this->layout['sts_start']] = 'STS';
        } else {
            $group[$this->layout['sts_start']] = 'STS';
            foreach ($stsColumns as $i => $col) {
                $sub[$this->layout['sts_start'] + $i] = (string) ($col['label'] ?? '');
            }
            $sub[$this->layout['sts_start'] + count($stsColumns)] = 'Nilai';
        }

        $group[$this->layout['sas_murni']] = 'N. Murni SAS';

        $sasColumns = array_values($this->data['sasColumns'] ?? []);
        if ($sasColumns === []) {
            $group[$this->layout['sas_start']] = 'SAS';
        } else {
            $group[$this->layout['sas_start']] = 'SAS';
            foreach ($sasColumns as $i => $col) {
                $sub[$this->layout['sas_start'] + $i] = (string) ($col['label'] ?? '');
            }
            $sub[$this->layout['sas_start'] + count($sasColumns)] = 'Nilai';
        }

        $group[$this->layout['rsa']] = 'RSA';
        $group[$this->layout['nr_murni']] = 'NR Murni';

        $group[$this->layout['penghargaan_start']] = 'Penghargaan Akademik';
        foreach (['Jujur', 'Disiplin', 'Peduli', 'Adab', 'Kehadiran', 'Keaktifan'] as $i => $label) {
            $sub[$this->layout['penghargaan_start'] + $i] = $label;
        }

        $group[$this->layout['nr_final']] = 'NR Final';

        if ($this->isHadits) {
            $group[$this->layout['hafalan']] = 'Jumlah Hafalan';
        }

        $group[$this->layout['jumlah']] = 'Jumlah';

        $group[$this->layout['formatif_start']] = 'Penilaian Asesmen Formatif';
        foreach (['LKPD', 'Diskusi', 'Kuis', 'Antarteman'] as $i => $label) {
            $sub[$this->layout['formatif_start'] + $i] = $label;
        }

        $group[$this->layout['rata']] = 'RATA-RATA';

        $rows[] = $group;
        $rows[] = $sub;

        $sumatifMap = $this->data['sumatifMap'] ?? collect();
        $shMap = $this->data['shMap'] ?? collect();
        $formatifMap = $this->data['formatifMap'] ?? collect();
        $stsComponentMap = $this->data['stsComponentMap'] ?? collect();
        $sasComponentMap = $this->data['sasComponentMap'] ?? collect();
        $penghargaanMap = $this->data['penghargaanMap'] ?? collect();
        $bobot = (float) ($this->data['bobot'] ?? 0);
        $rounding = $this->info['nilaiRounding'];

        foreach ($this->data['students'] as $i => $history) {
            $sid = $history->student_id;
            $n = $sumatifMap->get($sid);
            $fmt = $formatifMap->get($sid);
            $ph = $penghargaanMap->get($sid);
            $row = $this->blankRow();

            $row[0] = $i + 1;
            $row[1] = (string) ($history->student?->nis ?? '');
            $row[2] = $history->student?->name ?? '';

            $shVals = $shMap->get($sid) ?? [];

            foreach (array_values($this->data['columns'] ?? []) as $idx => $col) {
                $colId = (string) ($col['id'] ?? '');

                // Tab Mapel: S6 SELALU menampilkan NR Final Formatif.
                if ($colId === 's6') {
                    $row[$this->layout['sh_start'] + $idx] = $this->num($fmt?->nr_final, $rounding);
                    continue;
                }

                $row[$this->layout['sh_start'] + $idx] = $this->num($shVals[$colId] ?? null, $rounding);
            }

            $row[$this->layout['rs']] = $this->num($n?->rs, $rounding);
            $row[$this->layout['sts_murni']] = $this->num($n?->sts_murni, $rounding);

            if ($stsColumns === []) {
                $row[$this->layout['sts_start']] = $this->num($n?->sts, $rounding);
            } else {
                $vals = $stsComponentMap->get($sid) ?? [];
                foreach ($stsColumns as $idx => $col) {
                    $row[$this->layout['sts_start'] + $idx] = $this->num($vals[(string) ($col['id'] ?? '')] ?? null, $rounding);
                }
                $row[$this->layout['sts_start'] + count($stsColumns)] = $this->num($n?->sts, $rounding);
            }

            $row[$this->layout['sas_murni']] = $this->num($n?->sas_murni, $rounding);

            if ($sasColumns === []) {
                $row[$this->layout['sas_start']] = $this->num($n?->sas, $rounding);
            } else {
                $vals = $sasComponentMap->get($sid) ?? [];
                foreach ($sasColumns as $idx => $col) {
                    $row[$this->layout['sas_start'] + $idx] = $this->num($vals[(string) ($col['id'] ?? '')] ?? null, $rounding);
                }
                $row[$this->layout['sas_start'] + count($sasColumns)] = $this->num($n?->sas, $rounding);
            }

            $row[$this->layout['rsa']] = $this->num($n?->rsa, $rounding);
            $row[$this->layout['nr_murni']] = $this->num($n?->nr_murni, $rounding);

            foreach (['jujur', 'disiplin', 'peduli', 'adab', 'kehadiran', 'keaktifan'] as $idx => $field) {
                $row[$this->layout['penghargaan_start'] + $idx] = $ph?->{$field};
            }

            $nrFinal = $n?->nr_final !== null
                ? \App\Support\NilaiRounding::round((float) $n->nr_final, $rounding, 2)
                : null;

            $row[$this->layout['nr_final']] = $nrFinal === null ? '' : (float) $nrFinal;

            if ($this->isHadits) {
                $row[$this->layout['hafalan']] = $n?->jumlah_hafalan !== null ? (string) $n->jumlah_hafalan : '';
            }

            $row[$this->layout['jumlah']] = $nrFinal === null ? '' : (float) round($bobot * $nrFinal, 2);

            foreach (['skor_lkpd', 'skor_diskusi', 'skor_kuis', 'skor_antarteman'] as $idx => $field) {
                $row[$this->layout['formatif_start'] + $idx] = $fmt?->{$field};
            }

            $vals = array_filter([
                $fmt?->skor_lkpd, $fmt?->skor_diskusi, $fmt?->skor_kuis, $fmt?->skor_antarteman,
            ], fn ($v) => $v !== null);

            $row[$this->layout['rata']] = $vals === []
                ? ''
                : \App\Support\NilaiRounding::round(array_sum($vals) / count($vals), $rounding, 2);

            $rows[] = $row;
        }
    }

    // ── Buku tahfidz ───────────────────────────────────────────────

    private function tahfidzRows(array &$rows): void
    {
        $rows[] = [
            '#', 'NIS', 'Nama Santri', 'NPT', 'Ziyadah', 'Rabt', 'Tikrar',
            'STS', 'SAS', 'NR Final', 'Jumlah', 'Keterangan',
        ];

        $tahfidz = $this->data['tahfidzMap'] ?? [];
        $bobot = (float) ($this->data['bobot'] ?? 0);

        foreach ($this->data['students'] as $i => $history) {
            $sid = $history->student_id;
            $t = $tahfidz[$sid] ?? [];
            $nrFinal = $t['nr_final'] ?? null;

            $rows[] = $this->padRow([
                $i + 1,
                (string) ($history->student?->nis ?? ''),
                $history->student?->name ?? '',
                $this->num($t['npt'] ?? null, null),
                $this->num($t['ziyadah'] ?? null, null),
                $this->num($t['rabt'] ?? null, null),
                $this->num($t['tikrar'] ?? null, null),
                $this->num($t['sts'] ?? null, null),
                $this->num($t['sas'] ?? null, null),
                $this->num($nrFinal, null),
                $nrFinal === null ? '' : (float) round($bobot * (float) $nrFinal, 2),
                (string) ($t['ket'] ?? ''),
            ]);
        }
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 5, 'B' => 15, 'C' => 30];

        for ($i = 3; $i < $this->totalColumns; $i++) {
            $widths[$this->letter($i)] = 9;
        }

        if ($this->isTahfidz) {
            $widths['L'] = 24;
        } elseif (isset($this->layout['hafalan'])) {
            $widths[$this->letter($this->layout['hafalan'])] = 14;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet);
                $this->isTahfidz ? $this->styleTahfidzHeaders($sheet) : $this->styleUmumHeaders($sheet);
            },
        ];
    }

    private function styleTahfidzHeaders(Worksheet $sheet): void
    {
        foreach (range(0, 11) as $col) {
            $this->verticalHeader($sheet, $col, match (true) {
                $col <= 2 => self::FILL_IDENTITY,
                $col <= 6 => self::FILL_WARNING,
                $col <= 8 => self::FILL_AGAMA,
                $col === 9 => self::FILL_OK,
                $col === 10 => self::FILL_UMUM,
                default => self::FILL_LABEL,
            });
        }
    }

    private function styleUmumHeaders(Worksheet $sheet): void
    {
        foreach ([0, 1, 2, $this->layout['rs'], $this->layout['sts_murni'], $this->layout['sas_murni'],
            $this->layout['rsa'], $this->layout['nr_murni'], $this->layout['nr_final'],
            $this->layout['jumlah'], $this->layout['rata']] as $col) {
            $this->verticalHeader($sheet, $col, self::FILL_IDENTITY);
        }

        if (isset($this->layout['hafalan'])) {
            $this->verticalHeader($sheet, $this->layout['hafalan'], self::FILL_WARNING);
        }

        if ($this->layout['sh_count'] > 0) {
            $this->groupHeader($sheet, $this->layout['sh_start'], $this->layout['sh_start'] + $this->layout['sh_count'] - 1, self::FILL_UMUM);
        }

        if ($this->layout['sts_count'] === 1) {
            $this->verticalHeader($sheet, $this->layout['sts_start'], self::FILL_WARNING);
        } else {
            $this->groupHeader($sheet, $this->layout['sts_start'], $this->layout['sts_start'] + $this->layout['sts_count'] - 1, self::FILL_WARNING);
        }

        if ($this->layout['sas_count'] === 1) {
            $this->verticalHeader($sheet, $this->layout['sas_start'], self::FILL_INFO);
        } else {
            $this->groupHeader($sheet, $this->layout['sas_start'], $this->layout['sas_start'] + $this->layout['sas_count'] - 1, self::FILL_INFO);
        }

        $this->groupHeader($sheet, $this->layout['penghargaan_start'], $this->layout['penghargaan_start'] + 5, self::FILL_AGAMA);
        $this->groupHeader($sheet, $this->layout['formatif_start'], $this->layout['formatif_start'] + 3, self::FILL_LABEL);
    }

    private function num(mixed $value, $rounding): float|int|string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $rounded = $rounding === null
            ? (float) $value
            : \App\Support\NilaiRounding::round((float) $value, $rounding, 2);

        return $rounded === null ? '' : (float) $rounded;
    }
}
