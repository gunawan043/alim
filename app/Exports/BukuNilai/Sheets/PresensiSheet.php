<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\Concerns\GradeSheetBase;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet "Presensi Siswa".
 *
 * Buku umum  : rekap per pertemuan (atas) + rekap per santri satu semester (bawah).
 * Buku tahfidz: status tanggal terpilih + ringkasan H/T/S/I/A semester.
 *
 * Rekap per santri sengaja memuat SELURUH pertemuan semester itu, bukan hanya
 * bulan yang sedang dibuka di UI — di Excel rekap satu bulan akan menyesatkan.
 */
class PresensiSheet extends GradeSheetBase
{
    private array $data;

    private array $info;

    /** Baris header tabel rekap pertemuan. */
    private int $meetingHeaderRow = 7;

    /** Baris header tabel rekap santri (diisi saat array() disusun). */
    private int $studentHeaderRow = 7;

    public function __construct(array $data, array $info)
    {
        $this->data = $data;
        $this->info = $info;
        $this->totalColumns = 3;
        $this->infoMid = 2;
        $this->headerEndRow = 7;
        $this->dataStartRow = 8;
        $this->textColumns = [1];
    }

    public function title(): string
    {
        return 'Presensi Siswa';
    }

    public function array(): array
    {
        $rows = $this->beginRows(
            'PRESENSI SISWA — '.($this->info['subject'] ?? ''),
            $this->info['lines'],
        );

        if ($this->info['isTahfidz'] ?? false) {
            return $this->tahfidzRows($rows);
        }

        return $this->mapelRows($rows);
    }

    // ── Buku umum ──────────────────────────────────────────────────

    private function mapelRows(array $rows): array
    {
        $meetings = $this->data['meetings'];
        $labels = $this->data['labels'];

        $this->totalColumns = max(3, 3 + count($labels) + 2);

        // Tabel A — rekap per pertemuan
        $rows[] = ['#', 'Tanggal', 'Hari', 'Hadir', 'Izin', 'Sakit', 'Alpa', 'Total Siswa'];

        foreach ($meetings as $i => $m) {
            $rows[] = $this->padRow([
                $i + 1,
                $m['date']?->format('d/m/Y') ?? '',
                $m['day'],
                $m['hadir'],
                $m['izin'],
                $m['sakit'],
                $m['alpa'],
                $m['total'],
            ]);
        }

        // Jeda satu baris sebelum tabel B
        $rows[] = $this->blankRow();

        // Tabel B — rekap per santri
        $this->studentHeaderRow = count($rows) + 1;

        $header = ['#', 'NIS', 'Nama Siswa', ...$labels, 'Jml Pert.', 'Kehadiran (%)'];
        $rows[] = $this->padRow($header);

        foreach ($this->data['students'] as $i => $row) {
            $rows[] = $this->padRow([
                $i + 1,
                (string) ($row['student']?->nis ?? ''),
                $row['student']?->name ?? '',
                ...$row['per_meeting'],
                $row['total'],
                $row['kehadiran'],
            ]);
        }

        return $rows;
    }

    // ── Buku tahfidz ───────────────────────────────────────────────

    private function tahfidzRows(array $rows): array
    {
        $this->totalColumns = 9;
        $this->studentHeaderRow = 7;

        $rows[] = [
            '#', 'NIS', 'Nama Siswa', 'Presensi', 'Keterangan',
            'Hadir', 'Terlambat', 'Izin/Sakit', 'Alpa',
        ];

        foreach ($this->data['students'] as $i => $row) {
            $rows[] = $this->padRow([
                $i + 1,
                (string) ($row['student']?->nis ?? ''),
                $row['student']?->name ?? '',
                $this->statusLabel($row['status']),
                (string) ($row['ket'] ?? ''),
                $row['hadir'],
                $row['terlambat'],
                $row['izin'] + $row['sakit'],
                $row['alpa'],
            ]);
        }

        return $rows;
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpa',
            'belum_setor' => 'Belum setor',
            'belum_siap' => 'Belum siap',
            default => '–',
        };
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 5, 'B' => 15, 'C' => 32];

        if ($this->info['isTahfidz'] ?? false) {
            $widths['D'] = 12;
            $widths['E'] = 24;
            $widths['F'] = 8;
            $widths['G'] = 10;
            $widths['H'] = 11;
            $widths['I'] = 8;

            return $widths;
        }

        for ($i = 3; $i < $this->totalColumns; $i++) {
            $widths[$this->letter($i)] = 8;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $this->styleSheet($sheet);
                $this->styleBlocks($sheet);
            },
        ];
    }

    private function styleBlocks(Worksheet $sheet): void
    {
        $lastCol = $this->letter($this->totalColumns - 1);

        if ($this->info['isTahfidz'] ?? false) {
            $this->groupHeader($sheet, 0, 2, self::FILL_IDENTITY);
            $this->groupHeader($sheet, 3, 4, self::FILL_WARNING);
            $this->groupHeader($sheet, 5, 8, self::FILL_PRESENSI);

            return;
        }

        // Header tabel A
        $this->groupHeader($sheet, 0, 2, self::FILL_IDENTITY);
        $this->groupHeader($sheet, 3, 7, self::FILL_PRESENSI);

        // Header tabel B
        $h = $this->studentHeaderRow;
        $last = $this->letter($this->totalColumns - 1);

        $sheet->getStyle('A'.$h.':'.$last.$h)->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => self::FILL_LABEL]],
        ]);

        $this->fillRange($sheet, 0, 2, $h, $h, self::FILL_IDENTITY);
        $this->fillRange($sheet, 3, $this->totalColumns - 3, $h, $h, self::FILL_PRESENSI);
        $this->fillRange($sheet, $this->totalColumns - 2, $this->totalColumns - 1, $h, $h, self::FILL_WARNING);

        // Status H/T/S/I/A rata tengah
        if ($this->totalColumns > 5) {
            $start = $this->letter(3);
            $end = $this->letter($this->totalColumns - 3);
            $sheet->getStyle($start.($h + 1).':'.$end.$sheet->getHighestRow())
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $sheet->getStyle($lastCol.$h)->getAlignment()->setWrapText(true);
    }
}
