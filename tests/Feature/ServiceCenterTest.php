<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\ServiceCenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Service Center: menu WhatsApp di sidebar semua satuan kerja + pengaturannya.
 *
 * Yang dijaga:
 *  - tautan `wa.me` memakai template default dan nomor dalam format 62…,
 *  - menu tidak dirender sebelum nomor diisi atau saat dinonaktifkan,
 *  - Super Admin bisa mengubah nomor & template dari Pengaturan Sistem,
 *  - template kosong jatuh ke template default, bukan pesan kosong.
 */
class ServiceCenterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_system_admin' => true, 'is_active' => true]);
    }

    private function forgetCache(): void
    {
        Cache::forget('system_settings_map');
    }

    private function updateUrl(): string
    {
        return route('user.sa.system-settings.update', ['userId' => $this->admin->id]);
    }

    private function tabUrl(): string
    {
        return route('user.sa.system-settings.index', ['userId' => $this->admin->id, 'tab' => 'service-center']);
    }

    public function test_tautan_wa_memakai_template_default_dan_nomor_62(): void
    {
        ServiceCenter::storeNumber('0812-3456-7890');
        $this->forgetCache();

        $url = ServiceCenter::whatsappUrl();

        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $url);

        $message = rawurldecode(parse_url($url, PHP_URL_QUERY) === null ? '' : substr(parse_url($url, PHP_URL_QUERY), 5));
        $this->assertStringContainsString('Assalamu', $message);
        $this->assertStringContainsString('Izin melaporkan terkait sistem ALIM.', $message);
        $this->assertStringContainsString('*Perihal:*', $message);
        $this->assertStringContainsString('[Judul laporan]', $message);
        $this->assertStringContainsString('Terima kasih.', $message);
    }

    public function test_tanpa_nomor_menu_menjelaskan_belum_tersedia(): void
    {
        // Menu tetap ada (jalur bantuan jangan hilang), tetapi tidak mengirim
        // pengguna ke nomor yang salah — cukup penjelasan.
        $this->actingAs($this->admin)
            ->get(route('system.dashboard'))
            ->assertOk()
            ->assertSee('Service Center belum tersedia')
            ->assertDontSee('https://wa.me/', false);
    }

    public function test_menu_muncul_di_sidebar_setelah_nomor_diisi(): void
    {
        ServiceCenter::storeNumber('081234567890');
        $this->forgetCache();

        $this->actingAs($this->admin)
            ->get(route('system.dashboard'))
            ->assertOk()
            ->assertSee('Service Center')
            ->assertSee('https://wa.me/6281234567890', false);
    }

    public function test_menu_tetap_ada_tanpa_judul_grup_baru(): void
    {
        ServiceCenter::storeNumber('081234567890');
        $this->forgetCache();

        $html = $this->actingAs($this->admin)
            ->get(route('system.dashboard'))
            ->assertOk()
            ->getContent();

        // Satu grup "Bantuan & Laporan" saja; Service Center menempel di dalamnya.
        $this->assertSame(1, substr_count($html, 'Bantuan &amp; Laporan'));
        $this->assertStringContainsString('Kritik &amp; Saran / Bug', $html);
        $this->assertStringContainsString('https://wa.me/6281234567890', $html);
    }

    public function test_nomor_tujuan_kosong_memakai_nomor_pengirim_gateway(): void
    {
        \App\Support\ConnectApiConfig::rememberSenderNumber('628111222333');
        $this->forgetCache();

        $this->actingAs($this->admin)
            ->get(route('system.dashboard'))
            ->assertOk()
            ->assertSee('https://wa.me/628111222333', false);
    }

    public function test_menu_tidak_dirender_saat_dinonaktifkan(): void
    {
        ServiceCenter::storeNumber('081234567890');
        ServiceCenter::storeEnabled(false);
        $this->forgetCache();

        $this->actingAs($this->admin)
            ->get(route('system.dashboard'))
            ->assertOk()
            ->assertDontSee('Service Center');
    }

    public function test_super_admin_menyimpan_nomor_dan_template(): void
    {
        $this->actingAs($this->admin)
            ->from($this->tabUrl())
            ->post($this->updateUrl(), [
                'service_center_settings' => '1',
                'service_center_enabled' => '1',
                'service_center_numbers' => '081298765432',
                'service_center_template' => "Halo pusat, saya {{nama}} dari {{satuan_kerja}}.\nTahun {{tahun_ajaran}}.",
            ])
            ->assertRedirect($this->tabUrl())
            ->assertSessionHas('success');

        $this->forgetCache();

        $this->assertSame('6281298765432', ServiceCenter::number());
        $this->assertSame(
            "Halo pusat, saya Nama Pengguna dari .\nTahun .",
            ServiceCenter::render(['nama' => 'Nama Pengguna'])
        );
    }

    public function test_template_kosong_kembali_ke_default(): void
    {
        $this->actingAs($this->admin)
            ->from($this->tabUrl())
            ->post($this->updateUrl(), [
                'service_center_settings' => '1',
                'service_center_numbers' => '081234567890',
                'service_center_template' => '   ',
            ]);

        $this->forgetCache();

        $this->assertSame(ServiceCenter::DEFAULT_TEMPLATE, ServiceCenter::template());
    }

    public function test_nomor_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->from($this->tabUrl())
            ->post($this->updateUrl(), [
                'service_center_settings' => '1',
                'service_center_numbers' => 'telepon kantor',
            ])
            ->assertSessionHas('error');

        $this->forgetCache();

        $this->assertSame('', ServiceCenter::number());
    }

    public function test_hanya_super_admin_yang_membuka_tab(): void
    {
        $biasa = User::factory()->create(['is_active' => true]);

        $this->actingAs($biasa)
            ->get(route('user.sa.system-settings.index', ['userId' => $biasa->id, 'tab' => 'service-center']))
            ->assertForbidden();
    }

    public function test_template_tersimpan_terpisah_dari_nomor_wa_gateway(): void
    {
        $this->actingAs($this->admin)
            ->from($this->tabUrl())
            ->post($this->updateUrl(), [
                'service_center_settings' => '1',
                'service_center_numbers' => '081234567890',
            ]);

        $this->forgetCache();

        $this->assertSame('6281234567890', SystemSetting::get('service_center_number'));
        $this->assertNull(SystemSetting::get('wa_central_number'));
    }
}
