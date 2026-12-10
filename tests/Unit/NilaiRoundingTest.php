<?php

namespace Tests\Unit;

use App\Support\NilaiRounding;
use PHPUnit\Framework\TestCase;

class NilaiRoundingTest extends TestCase
{
    public function test_terdekat_membulatkan_setengah_ke_atas(): void
    {
        // PHP round() bawaan membulatkan setengah ke bilangan genap
        // (88,5 → 88); aturan sekolah mengharapkan 88,5 → 89.
        $this->assertSame(89.0, NilaiRounding::round(88.5, NilaiRounding::NEAREST));
        $this->assertSame(89.0, NilaiRounding::round(88.5001, NilaiRounding::NEAREST));
        $this->assertSame(88.0, NilaiRounding::round(88.4999, NilaiRounding::NEAREST));
        $this->assertSame(88.0, NilaiRounding::round(88.49, NilaiRounding::NEAREST));

        $this->assertSame(1.0, NilaiRounding::round(0.5, NilaiRounding::NEAREST));
        $this->assertSame(2.0, NilaiRounding::round(1.5, NilaiRounding::NEAREST));
        $this->assertSame(3.0, NilaiRounding::round(2.5, NilaiRounding::NEAREST));
        $this->assertSame(90.0, NilaiRounding::round(89.5, NilaiRounding::NEAREST));
        $this->assertSame(100.0, NilaiRounding::round(99.5, NilaiRounding::NEAREST));
    }

    public function test_bulat_ke_atas_dan_desimal_tidak_berubah(): void
    {
        $this->assertSame(89.0, NilaiRounding::round(88.1, NilaiRounding::UP));
        $this->assertSame(88.0, NilaiRounding::round(88.0, NilaiRounding::UP));
        $this->assertSame(88.5, NilaiRounding::round(88.5, NilaiRounding::DECIMAL, 1));
        $this->assertNull(NilaiRounding::round(null, NilaiRounding::NEAREST));
    }

    public function test_format_memakai_aturan_setengah_ke_atas(): void
    {
        $this->assertSame('89', NilaiRounding::format(88.5, NilaiRounding::NEAREST));
        $this->assertSame('88', NilaiRounding::format(88.4, NilaiRounding::NEAREST));
        $this->assertSame('89', NilaiRounding::formatTrimmed(88.5, NilaiRounding::NEAREST, 2, '-'));
    }
}
