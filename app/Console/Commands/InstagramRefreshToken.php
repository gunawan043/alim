<?php

namespace App\Console\Commands;

use App\Services\Media\InstagramFeedService;
use Illuminate\Console\Command;

/**
 * Perpanjang access token Instagram (long-lived, 60 hari). Dijadwalkan
 * mingguan agar feed Beranda tidak berhenti diam-diam.
 */
class InstagramRefreshToken extends Command
{
    protected $signature = 'instagram:refresh-token';

    protected $description = 'Perpanjang access token Instagram resmi pondok';

    public function handle(InstagramFeedService $service): int
    {
        if ($service->refreshToken()) {
            $this->info('Token Instagram diperbarui.');

            return self::SUCCESS;
        }

        $this->warn('Token Instagram belum diatur atau gagal diperbarui.');

        return self::FAILURE;
    }
}
