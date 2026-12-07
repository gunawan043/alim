<?php

namespace App\Exports\BukuNilai\Sheets;

use App\Exports\LegerExport;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Sheet Leger STS / SAS di dalam workbook Buku Nilai.
 *
 * Isinya didelegasikan penuh ke LegerExport supaya file export dan unduhan
 * leger yang sudah ada tidak pernah berbeda. Dipakai lewat komposisi (bukan
 * inheritance) karena properti LegerExport bersifat private.
 */
class LegerSheet implements Export, FromArray, WithColumnWidths, WithEvents, WithTitle
{
    private LegerExport $inner;

    private string $jenis;

    public function __construct(array $data)
    {
        $this->inner = new LegerExport($data);
        $this->jenis = ($data['jenis'] ?? 'sts') === 'sas' ? 'sas' : 'sts';
    }

    public function title(): string
    {
        return $this->jenis === 'sas' ? 'Leger SAS' : 'Leger STS';
    }

    public function array(): array
    {
        return $this->inner->array();
    }

    public function columnWidths(): array
    {
        return $this->inner->columnWidths();
    }

    public function registerEvents(): array
    {
        return $this->inner->registerEvents();
    }
}
