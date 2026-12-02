<?php

namespace Tests\Feature;

use App\Support\ScheduledReport;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Penjadwal produksi tidak boleh memasang emailOutputOnFailure dengan alamat
 * kosong: Laravel memanggil Mailer::raw() tanpa To/Cc/Bcc dan melempar
 * "An email must have a To, Cc, or Bcc header" setiap kali jadwal gagal
 * (pernah 1.390 error/jam dan memicu server 504).
 */
class ScheduleOutputEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_tanpa_alamat_admin_tidak_ada_callback_tambahan(): void
    {
        config(['mail.admin_address' => null]);

        $event = ScheduledReport::emailIfConfigured(
            (new Schedule)->command('inspire')->everyMinute()
        );

        $this->assertSame([], $this->afterCallbacks($event), 'Email tidak boleh dipasang bila alamat kosong.');
    }

    public function test_alamat_admin_terpasang_bila_diisi(): void
    {
        config(['mail.admin_address' => 'admin@contoh.test']);

        $event = ScheduledReport::emailIfConfigured(
            (new Schedule)->command('inspire')->everyMinute()
        );

        $this->assertCount(1, $this->afterCallbacks($event), 'Email dipasang saat alamat admin diisi.');
    }

    public function test_jadwal_aplikasi_tetap_tersusun(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_tabel_todo_comments_tersedia(): void
    {
        $this->assertTrue(
            Schema::hasTable('todo_comments'),
            'todo:send-reminders setiap menit membutuhkan tabel todo_comments.'
        );
    }

    /**
     * Callback after-hook (laporan email) pada event jadwal.
     *
     * @return array<int, mixed>
     */
    private function afterCallbacks($event): array
    {
        $property = new \ReflectionProperty($event, 'afterCallbacks');
        $property->setAccessible(true);

        return $property->getValue($event);
    }
}
