<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Email Tujuan Uji Coba" harus benar-benar tersimpan. Sebelumnya nilai ini
 * hanya dibaca sesaat saat tombol Test Email ditekan lalu dibuang, sehingga
 * halaman selalu menampilkan ulang email akun yang login.
 */
class TestEmailTujuanTersimpanTest extends TestCase
{
    use RefreshDatabase;

    public function test_display_values_memuat_tujuan_uji(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'test_email_to'],
            ['value' => 'tujuan@contoh.id', 'group' => 'mail']
        );

        $values = app(\App\Services\SystemMailSettingsService::class)->displayValues();

        $this->assertArrayHasKey('test_email_to', $values);
        $this->assertSame('tujuan@contoh.id', $values['test_email_to']);
    }

    public function test_nilai_tersimpan_terbaca_kembali(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'test_email_to'],
            ['value' => 'simpan@contoh.id', 'group' => 'mail']
        );

        $this->assertSame(
            'simpan@contoh.id',
            SystemSetting::where('key', 'test_email_to')->value('value')
        );
    }
}
