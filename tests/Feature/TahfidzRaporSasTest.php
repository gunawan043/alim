<?php

namespace Tests\Feature;

use App\Models\TahfidzGradebook;
use App\Services\TahfidzGradebookCalculator;
use App\Services\TahfidzWeightService;
use Tests\TestCase;

/**
 * Nilai Rapor SAS format tahfidz memakai bobot departemen yang sama dengan
 * NR Final: NPT 25 · Ziyadah 10 · Rabt 10 · Tikrar 10 · STS 20 · SAS 25.
 */
class TahfidzRaporSasTest extends TestCase
{
    private const BOBOT = [
        'npt' => 25.0,
        'ziyadah' => 10.0,
        'rabt' => 10.0,
        'tikrar' => 10.0,
        'sts' => 20.0,
        'sas' => 25.0,
    ];

    private const NILAI = [
        'npt' => 100,
        'ziyadah' => 92,
        'rabt' => 91,
        'tikrar' => 89,
        'sts' => 95,
        'sas' => 94,
    ];

    public function test_rapor_sas_memakai_seluruh_komponen_berbobot(): void
    {
        $raporSas = app(TahfidzGradebookCalculator::class)->raporSas(self::NILAI, self::BOBOT);

        // (100×25 + 92×10 + 91×10 + 89×10 + 95×20 + 94×25) / 100 = 94.70
        $this->assertSame(94.7, $raporSas);
    }

    public function test_rapor_sas_dinormalisasi_ke_komponen_yang_terisi(): void
    {
        // Hanya NPT dan SAS yang terisi: (100×25 + 80×25) / 50 = 90.
        $raporSas = app(TahfidzGradebookCalculator::class)->raporSas(
            ['npt' => 100, 'sas' => 80],
            self::BOBOT,
        );

        $this->assertSame(90.0, $raporSas);
    }

    public function test_rapor_sas_kosong_bila_semua_komponen_kosong(): void
    {
        $this->assertNull(app(TahfidzGradebookCalculator::class)->raporSas([], self::BOBOT));
    }

    public function test_rapor_sts_tetap_tanpa_sas(): void
    {
        $raporSts = app(TahfidzGradebookCalculator::class)->raporSts(self::NILAI, self::BOBOT);

        // Tanpa SAS, bobot ternormalisasi ke 75:
        // (100×25 + 92×10 + 91×10 + 89×10 + 95×20) / 75 = 94.93
        $this->assertSame(94.93, $raporSts);
    }

    public function test_bobot_bawaan_sesuai_keputusan_departemen(): void
    {
        $this->assertSame(self::BOBOT, TahfidzWeightService::DEFAULT_GANJIL);
        $this->assertSame(self::BOBOT, TahfidzWeightService::DEFAULT_GENAP);
        $this->assertSame([], app(TahfidzGradebookCalculator::class)->validateWeights(self::BOBOT));
    }
}
