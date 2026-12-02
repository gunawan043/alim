<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Services\Notifications\WhatsAppGatewayService;
use App\Support\NotificationPacing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Jeda kirim melindungi nomor WhatsApp dari pemblokiran akibat pengiriman
 * massal. Diuji tanpa benar-benar menunggu: waktu digeser lewat cache dan
 * pengaturan disuntik lewat parameter override.
 */
class WhatsAppSendGapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        SystemSetting::set('wa_enabled', '1', 'whatsapp');
        SystemSetting::set('wa_provider', 'log', 'whatsapp');
        SystemSetting::set('wa_send_gap', '0', 'whatsapp');
        SystemSetting::set('wa_send_burst', '10', 'whatsapp');
        SystemSetting::set('wa_send_window', '60', 'whatsapp');
        SystemSetting::set('wa_quiet_hours_enabled', '0', 'notifications');

        Cache::forget('system_settings_map');
    }

    private function gateway(): WhatsAppGatewayService
    {
        // Instance baru sengaja dibuat agar terbukti hitungan dibagi lewat
        // cache, bukan disimpan di properti objek.
        return new WhatsAppGatewayService;
    }

    /**
     * Panggil respectSendGap langsung, tanpa lewat provider.
     *
     * Pengaturan jeda selalu diberikan eksplisit supaya test tidak bergantung
     * pada jam dinding (jam tenang bisa menahan pengiriman).
     *
     * @param  array{gap:int, burst:int, window:int, jitter:int, hourly_limit:int}  $pacing
     */
    private function tick(WhatsAppGatewayService $gateway, array $pacing, string $event = ''): float
    {
        $method = new \ReflectionMethod($gateway, 'respectSendGap');
        $method->setAccessible(true);

        // Hitungan jeda memakai time() sungguhan, jadi nilai di cache harus
        // memakai time() juga — bukan waktu palsu Carbon.
        $start = microtime(true);
        $method->invoke($gateway, $event, $pacing);

        return microtime(true) - $start;
    }

    /** @return array{gap:int, burst:int, window:int, jitter:int, hourly_limit:int} */
    private function pacing(int $gap, int $burst = 10, int $window = 60): array
    {
        return ['gap' => $gap, 'burst' => $burst, 'window' => $window, 'jitter' => 0, 'hourly_limit' => 0];
    }

    public function test_jeda_nol_tidak_membatasi_apa_pun(): void
    {
        $gateway = $this->gateway();
        $start = microtime(true);

        for ($i = 0; $i < 30; $i++) {
            $this->tick($gateway, $this->pacing(0));
        }

        $this->assertLessThan(2.0, microtime(true) - $start, 'Jeda 0 harus benar-benar tanpa menunggu.');
    }

    public function test_jeda_aktif_hanya_setelah_kuota_awal_habis(): void
    {
        $gateway = $this->gateway();
        $pacing = $this->pacing(5, 2);

        $this->tick($gateway, $pacing);
        $this->assertSame(1, (int) Cache::get('wa:pace:count'));

        // Kiriman kedua masih dalam kuota awal: tidak menunggu.
        $this->assertLessThan(1.0, $this->tick($gateway, $pacing));

        // Kiriman ketiga melewati kuota: harus menunggu 5 detik.
        $this->assertGreaterThanOrEqual(4.0, $this->tick($gateway, $pacing));
        $this->assertSame(3, (int) Cache::get('wa:pace:count'));
    }

    public function test_hitungan_dipakai_bersama_antar_instance(): void
    {
        $pacing = $this->pacing(3, 1);

        $this->tick(new WhatsAppGatewayService, $pacing);
        Cache::put('wa:pace:last', time() - 10, 3600);

        // Instance berbeda tetap melihat hitungan yang sama dan tidak menunggu
        // karena jeda 3 detik sudah terlewati 10 detik lalu.
        $this->assertLessThan(1.0, $this->tick(new WhatsAppGatewayService, $pacing));
        $this->assertSame(2, (int) Cache::get('wa:pace:count'));
    }

    public function test_rentetan_baru_setelah_idle_kembali_tanpa_jeda(): void
    {
        $pacing = $this->pacing(5, 1);

        $this->tick($this->gateway(), $pacing);

        // Broadcast kedua terjadi setelah idle lebih lama dari periode: kuota
        // tanpa jeda pulih, jadi tidak ikut menunggu sisa broadcast pertama.
        Cache::put('wa:pace:last', time() - 61, 3600);

        $this->assertLessThan(1.0, $this->tick($this->gateway(), $pacing));
        $this->assertSame(1, (int) Cache::get('wa:pace:count'));
    }

    public function test_jeda_per_jenis_notifikasi_mengalahkan_jeda_global(): void
    {
        SystemSetting::set('wa_send_gap', '5', 'notifications');
        SystemSetting::set('wa_event_gap_violation_recorded', '30', 'notifications');
        Cache::forget('system_settings_map');

        $this->assertSame(5, NotificationPacing::forEvent('permit_approved')['gap']);
        $this->assertSame(30, NotificationPacing::forEvent('violation_recorded')['gap']);
    }

    public function test_jeda_channel_dipakai_bila_jenis_tidak_diatur(): void
    {
        SystemSetting::set('wa_send_gap', '5', 'notifications');
        SystemSetting::set('notif_channel_gap_wa', '9', 'notifications');
        Cache::forget('system_settings_map');

        $this->assertSame(9, NotificationPacing::forEvent('permit_approved')['gap']);
    }

    public function test_jam_tenang_menahan_pesan_biasa_tetapi_bukan_otp(): void
    {
        SystemSetting::set('wa_quiet_hours_enabled', '1', 'notifications');
        SystemSetting::set('wa_quiet_hours_start', '22:00', 'notifications');
        SystemSetting::set('wa_quiet_hours_end', '06:00', 'notifications');
        Cache::forget('system_settings_map');

        $this->assertTrue(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 23:30:00')));
        $this->assertTrue(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 05:59:00')));
        $this->assertFalse(NotificationPacing::isQuietNow(Carbon::parse('2026-12-02 12:00:00')));

        // Notifikasi biasa ditahan; OTP tetap boleh lewat.
        Carbon::setTestNow(Carbon::parse('2026-12-02 23:30:00'));

        try {
            $gateway = $this->gateway();
            $method = new \ReflectionMethod($gateway, 'respectSendGap');
            $method->setAccessible(true);

            $method->invoke($gateway, 'permit_approved', $this->pacing(0));
            $this->assertTrue($gateway->wasDeferred(), 'Notifikasi biasa harus ditahan saat jam tenang.');

            $otp = $this->gateway();
            $method->invoke($otp, 'otp', $this->pacing(0));
            $this->assertFalse($otp->wasDeferred(), 'OTP tidak boleh ditahan jam tenang.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_batas_per_jam_menahan_pesan_berikutnya(): void
    {
        Cache::put('wa:pace:hourly:wa:'.now()->format('YmdH'), 5, now()->addHour());

        $gateway = $this->gateway();
        $method = new \ReflectionMethod($gateway, 'respectSendGap');
        $method->setAccessible(true);

        $method->invoke($gateway, 'permit_approved', [
            'gap' => 1, 'burst' => 10, 'window' => 60, 'jitter' => 0, 'hourly_limit' => 5,
        ]);

        $this->assertTrue($gateway->wasDeferred(), 'Pesan berikutnya harus ditunda saat batas per jam tercapai.');
    }
}
