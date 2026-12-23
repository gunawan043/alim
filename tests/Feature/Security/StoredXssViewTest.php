<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Teks bebas dari pengguna (peraturan asrama) harus di-escape saat dicetak.
 */
class StoredXssViewTest extends TestCase
{
    public function test_regulation_print_escapes_content(): void
    {
        $regulation = (object) [
            'name' => 'Peraturan Uji',
            'description' => 'Deskripsi',
            'content' => "Baris 1\n<script>alert('xss')</script>",
            'created_at' => Carbon::parse('2026-12-01'),
            'category' => (object) ['name' => 'Umum'],
        ];

        URL::defaults(['userId' => '00000000-0000-0000-0000-000000000001']);
        $html = view('dormitory.regulations.print', ['regulation' => $regulation])->render();

        $this->assertStringNotContainsString("<script>alert('xss')</script>", $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('Baris 1<br', $html);
    }
}
