<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Support\NotificationPacing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Halaman Pengaturan Sistem → Notifikasi: jeda per jenis notifikasi.
 *
 * Yang dijaga:
 *  - tab tampil dengan bagian utama (jeda, channel, jam tenang) aktif,
 *  - tombol simpan terpisah tidak saling menimpa,
 *  - jeda kosong kembali ke default, bukan 0 (tanpa jeda),
 *  - jam tenang menyimpan rentang yang melewati tengah malam.
 */
class NotificationPacingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->admin = User::factory()->create(['is_system_admin' => true, 'is_active' => true]);
    }

    private function tabUrl(): string
    {
        return route('user.sa.system-settings.index', ['userId' => $this->admin->id, 'tab' => 'notifications']);
    }

    private function save(array $payload)
    {
        $response = $this->actingAs($this->admin)
            ->from($this->tabUrl())
            ->post(route('user.sa.system-settings.update', ['userId' => $this->admin->id]), array_merge(
                ['notification_settings' => '1'],
                $payload
            ));

        // Kegagalan validasi akan tampil sebagai redirect balik dengan error.
        $this->assertFalse($response->getSession()->has('errors'), 'Validasi gagal: '.json_encode($response->getSession()->get('errors')?->all() ?? []));

        return $response;
    }

    private function forget(): void
    {
        Cache::forget('system_settings_map');
    }

    public function test_tab_menampilkan_bagian_jeda_dan_jam_tenang(): void
    {
        $this->actingAs($this->admin)
            ->get($this->tabUrl())
            ->assertOk()
            ->assertSee('Jeda Pengiriman')
            ->assertSee('Jeda khusus WhatsApp')
            ->assertSee('Channel &amp; Jeda Khusus', false)
            ->assertSee('Jam Tenang');
    }

    public function test_tabel_channel_punya_pencarian(): void
    {
        $html = $this->actingAs($this->admin)
            ->get($this->tabUrl())
            ->assertOk()
            ->assertSee('Cari nama notifikasi')
            ->getContent();

        // Pencarian butuh penanda pada tiap baris agar bisa menyaring.
        $this->assertStringContainsString('class="notif-event-row" data-search=', $html);
        $this->assertStringContainsString('data-group=', $html);
    }

    public function test_simpan_jeda_global_dan_jeda_khusus_jenis(): void
    {
        $this->save([
            'save_pacing' => '1',
            'wa_send_gap' => '7',
            'wa_send_burst' => '4',
            'wa_send_window' => '90',
            'wa_send_jitter' => '3',
            'wa_send_hourly_limit' => '150',
            'channel_gap' => ['wa' => '9'],
        ])->assertRedirect($this->tabUrl());

        $this->forget();

        $global = NotificationPacing::global();
        $this->assertSame(7, $global['gap']);
        $this->assertSame(4, $global['burst']);
        $this->assertSame(90, $global['window']);
        $this->assertSame(3, $global['jitter']);
        $this->assertSame(150, $global['hourly_limit']);

        // Jenis tanpa jeda khusus memakai jeda channel WhatsApp.
        $this->assertSame(9, NotificationPacing::forEvent('permit_approved')['gap']);
    }

    public function test_jeda_channel_tidak_diatur_mengikuti_jeda_default(): void
    {
        // Form mengirim channel_gap[wa] berisi angka default, jadi yang perlu
        // dijaga adalah aturan baca: channel tanpa angka berarti ikut default.
        $this->save([
            'save_pacing' => '1',
            'wa_send_gap' => '6',
            'channel_gap' => ['email' => '1'],
        ]);

        $this->forget();

        $this->assertNull(NotificationPacing::channelGapInput('wa'));
        $this->assertSame('1', NotificationPacing::channelGapInput('email'));
        $this->assertSame(6, NotificationPacing::forEvent('permit_approved')['gap']);
    }

    public function test_jeda_per_jenis_disimpan_dari_tabel_channel(): void
    {
        $this->save([
            'save_events' => '1',
            'wa_send_gap' => '6',
            'event_gap' => [
                'violation_recorded' => '45',
                'permit_approved' => '',
            ],
        ]);

        $this->forget();

        $this->assertSame(45, NotificationPacing::forEvent('violation_recorded')['gap']);
        $this->assertSame(6, NotificationPacing::forEvent('permit_approved')['gap']);
        $this->assertSame('45', NotificationPacing::eventGapInput('violation_recorded'));
        $this->assertNull(NotificationPacing::eventGapInput('permit_approved'));
    }

    public function test_simpan_jeda_tidak_menimpa_matriks_channel(): void
    {
        SystemSetting::set('notification_channel_matrix', json_encode([
            'permit_approved' => ['wa' => true, 'email' => false],
        ]), 'notifications');
        $this->forget();

        $this->save(['save_pacing' => '1', 'wa_send_gap' => '8']);

        $this->forget();

        $this->assertSame(
            ['permit_approved' => ['wa' => true, 'email' => false]],
            json_decode((string) SystemSetting::get('notification_channel_matrix'), true)
        );
    }

    public function test_jam_tenang_menyimpan_rentang_lewat_tengah_malam(): void
    {
        $this->save([
            'save_quiet' => '1',
            'quiet_enabled' => '1',
            'quiet_start' => '21:30',
            'quiet_end' => '05:15',
        ]);

        $this->forget();

        $quiet = NotificationPacing::quietHours();
        $this->assertTrue($quiet['enabled']);
        $this->assertSame('21:30', $quiet['start']);
        $this->assertSame('05:15', $quiet['end']);

        $this->assertTrue(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 23:00:00')));
        $this->assertTrue(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 01:00:00')));
        $this->assertFalse(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 06:00:00')));
    }

    public function test_jam_tidak_valid_ditolak(): void
    {
        $response = $this->actingAs($this->admin)->from($this->tabUrl())
            ->post(route('user.sa.system-settings.update', ['userId' => $this->admin->id]), [
            'save_quiet' => '1',
            'quiet_enabled' => '1',
            'notification_settings' => '1',
            'save_quiet' => '1',
            'quiet_enabled' => '1',
            'quiet_start' => '25:99',
            'quiet_end' => '06:00',
        ]);

        // Validasi format jam menahan simpanan: kembali ke halaman dengan error,
        // bukan menyimpan jam yang tidak masuk akal.
        $response->assertSessionHasErrors('quiet_start');
        $this->assertNotSame('25:99', NotificationPacing::quietHours()['start']);
    }
}
