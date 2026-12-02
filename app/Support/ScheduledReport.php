<?php

namespace App\Support;

use Illuminate\Console\Scheduling\Event;

/**
 * Laporan email untuk jadwal (schedule) yang gagal.
 *
 * `emailOutputOnFailure(config('mail.admin_address'))` dengan alamat kosong
 * membuat Laravel memanggil Mailer::raw() tanpa To/Cc/Bcc, melempar
 * LogicException setiap kali jadwal gagal, dan membanjiri log (pernah
 * memicu 1.390 error/jam dan server 504). Gunakan method ini agar email
 * hanya dipasang bila alamat admin memang diisi.
 */
class ScheduledReport
{
    public static function emailIfConfigured(Event $event): Event
    {
        $address = trim((string) config('mail.admin_address'));

        if ($address === '') {
            return $event;
        }

        return $event->emailOutputOnFailure($address);
    }
}
