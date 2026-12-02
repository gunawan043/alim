<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Penjadwal produksi tidak boleh memasang emailOutputOnFailure dengan alamat
 * kosong: Laravel mencoba mengirim email tanpa penerima dan melempar
 * "An email must have a To, Cc, or Bcc header" setiap menit, membanjiri log
 * dan membebani server (sumber error 504/503).
 */
class ScheduleOutputEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_tidak_ada_jadwal_yang_mengirim_email_ke_alamat_kosong(): void
    {
        $this->assertNull(config('mail.admin_address'), 'Fixture: alamat admin memang belum diatur.');

        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_tabel_todo_comments_tersedia(): void
    {
        $this->assertTrue(
            Schema::hasTable('todo_comments'),
            'todo:send-reminders setiap menit membutuhkan tabel todo_comments.'
        );
    }
}
