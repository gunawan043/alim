<?php

namespace Tests\Unit;

use App\Services\SumatifKomponenService;
use PHPUnit\Framework\TestCase;

class SumatifKomponenBobotTest extends TestCase
{
    private function service(): SumatifKomponenService
    {
        return new SumatifKomponenService();
    }

    public function test_tanpa_bobot_memakai_rata_rata_biasa(): void
    {
        $columns = [
            ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => null],
            ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => null],
        ];

        $this->assertSame(75.0, $this->service()->average(['praktik' => 80, 'tulis' => 70], $columns));
    }

    public function test_dengan_bobot_memakai_rata_rata_tertimbang(): void
    {
        // Praktik 40%, Tulis 60%: (80×40 + 70×60) ÷ 100 = 74
        $columns = [
            ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 40.0],
            ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 60.0],
        ];

        $this->assertSame(74.0, $this->service()->average(['praktik' => 80, 'tulis' => 70], $columns));
    }

    public function test_bobot_tidak_harus_berjumlah_seratus(): void
    {
        // (90×1 + 80×3) ÷ 4 = 82,5
        $columns = [
            ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 1.0],
            ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 3.0],
        ];

        $this->assertSame(82.5, $this->service()->average(['praktik' => 90, 'tulis' => 80], $columns));
    }

    public function test_komponen_kosong_tidak_ikut_menekan_nilai(): void
    {
        // Tulis belum dinilai: hanya Praktik yang dihitung, bukan dianggap 0.
        $columns = [
            ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 40.0],
            ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 60.0],
        ];

        $this->assertSame(80.0, $this->service()->average(['praktik' => 80, 'tulis' => null], $columns));
    }

    public function test_semua_kosong_menghasilkan_null(): void
    {
        $columns = [
            ['id' => 'praktik', 'label' => 'Praktik', 'bobot' => 50.0],
            ['id' => 'tulis', 'label' => 'Tulis', 'bobot' => 50.0],
        ];

        $this->assertNull($this->service()->average(['praktik' => null, 'tulis' => ''], $columns));
    }
}
