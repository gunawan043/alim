<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Asesmen Formatif" — mengikuti wizard4.blade.php (#formatif-table).
 *
 * Header dua baris: tiap aspek (LKPD, Diskusi, Kuis, Antarteman) membentang
 * seluruh kolomnya + satu kolom "Rata", lalu NR Final dan Ket.
 */
class FormatifSheet extends GradeSheetBase
{
    private const ASPECTS = [
        'lkpd' => 'Mengerjakan LKPD',
        'diskusi' => 'Diskusi Kelompok',
        'kuis' => 'Kuis/Tes Singkat',
        'antarteman' => 'Penilaian Antarteman',
    ];

    private array $data;

    private array $info;

    /** @var array<string, list<string>> */
    private array $formatifColumns = [];

    /** @var array<string, int> */
    private array $divisors = [];

    /** @var array<string, array{start: int, count: int, avg: int}> */
    private array $layout = [];

    private int $colNrFinal = 0;

    private int $colKet = 0;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->formatifColumns = $data['formatifColumns'] ?? [];
        $this->divisors = $data['formatifDivisors'] ?? [];

        $this->buildLayout();

        $this->infoMid = intdiv($this->totalColumns, 2);
        $this->headerEndRow = 8;
        $this->dataStartRow = 9;
        $this->textColumns = [1];
    }

    public function title(): string
    {
        return 'Asesmen Formatif';
    }

    private function buildLayout(): void
    {
        $c = 3;

        foreach (array_keys(self::ASPECTS) as $aspect) {
            $cols = $this->formatifColumns[$aspect] ?? ['1', '2', '3', '4'];
            $count = count($cols);

            $this->layout[$aspect] = ['start' => $c, 'count' => $count, 'avg' => $c + $count];
            $c += $count + 1;
        }

        $this->colNrFinal = $c++;
        $this->colKet = $c++;

        $this->totalColumns = $c;
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'ASESMEN FORMATIF — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        $group = $this->blankRow();
        $sub = $this->blankRow();

        $group[0] = '#';
        $group[1] = 'NIS';
        $group[2] = 'Nama Siswa';

        foreach (self::ASPECTS as $aspect => $label) {
            $l = $this->layout[$aspect];
            $group[$l['start']] = $label;

            foreach ($this->formatifColumns[$aspect] ?? ['1', '2', '3', '4'] as $i => $colLabel) {
                $sub[$l['start'] + $i] = (string) $colLabel;
            }
            $sub[$l['avg']] = 'Rata';
        }

        $group[$this->colNrFinal] = 'NR Final';
        $group[$this->colKet] = 'Ket.';

        $rows[] = $group;
        $rows[] = $sub;

        $formatifMap = $this->data['formatifMap'] ?? collect();

        foreach ($this->data['students'] as $i => $history) {
            $sid = $history->student_id;
            $n = $formatifMap->get($sid);
            $row = $this->blankRow();

            $row[0] = $i + 1;
            $row[1] = (string) ($history->student?->nis ?? '');
            $row[2] = $history->student?->name ?? '';

            foreach (array_keys(self::ASPECTS) as $aspect) {
                $l = $this->layout[$aspect];

                $scores = array_values((array) ($n?->{$aspect.'_scores'} ?? []));

                if ($scores === []) {
                    $single = $n?->{'skor_'.$aspect};
                    $scores = $single !== null ? [(float) $single] : [];
                }

                // Nilai terisi saja — pembagi tetap angka kelas (sama dengan UI).
                $filled = array_values(array_filter($scores, fn ($v) => $v !== null && $v !== ''));
                $divisor = (int) ($this->divisors[$aspect] ?? max(1, count($filled)));
                $divisor = max(1, $divisor);

                foreach ($scores as $idx => $value) {
                    if ($idx >= $l['count']) {
                        break;
                    }
                    $row[$l['start'] + $idx] = $value === null || $value === '' ? '' : (float) $value;
                }

                $row[$l['avg']] = $filled === []
                    ? ''
                    : round(array_sum(array_map('floatval', $filled)) / $divisor, 2);
            }

            $row[$this->colNrFinal] = $n?->nr_final !== null ? (float) $n->nr_final : '';
            $row[$this->colKet] = (string) ($n?->ket ?? '');

            $rows[] = $row;
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 5, 'B' => 15, 'C' => 30];

        for ($i = 3; $i < $this->totalColumns; $i++) {
            $widths[$this->letter($i)] = $i === $this->colKet ? 22 : 8;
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
        foreach ([0, 1, 2] as $col) {
            $this->verticalHeader($sheet, $col, self::FILL_IDENTITY);
        }

        $palette = [self::FILL_UMUM, self::FILL_AGAMA, self::FILL_WARNING, self::FILL_INFO];
        $i = 0;

        foreach (array_keys(self::ASPECTS) as $aspect) {
            $l = $this->layout[$aspect];
            $rgb = $palette[$i % count($palette)];

            $this->groupHeader($sheet, $l['start'], $l['avg'], $rgb);
            $this->fillRange($sheet, $l['avg'], $l['avg'], $this->headerEndRow, $this->headerEndRow, self::FILL_LABEL);

            $i++;
        }

        $this->verticalHeader($sheet, $this->colNrFinal, self::FILL_OK);
        $this->verticalHeader($sheet, $this->colKet, self::FILL_IDENTITY);
    }
}
