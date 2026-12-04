<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Periksa kesegaran backup harian.
 *
 * Scheduler hanya melihat exit code proses `artisan`, bukan apakah backup
 * benar-benar terbentuk. Pada 2026-12-04 backup harian berhenti tanpa
 * peringatan karena `proc_open` dinonaktifkan hosting; jadwal tetap tercatat
 * "DONE" padahal tidak ada berkas baru. Command ini membuat kondisi itu
 * terlihat dan dapat dijadwalkan untuk memberi peringatan.
 */
class CheckBackupFreshness extends Command
{
    protected $signature = 'app:backup:check {--max-age-hours=30 : Batas usia backup terbaru sebelum dianggap basi}';

    protected $description = 'Pastikan backup database terbaru masih segar.';

    public function handle(): int
    {
        $maxAge = max(1, (int) $this->option('max-age-hours'));
        $batas = now()->subHours($maxAge);

        $terbaru = collect(File::glob(storage_path('app/backups').'/backup_*'))
            ->filter(fn ($file) => preg_match('/\.(sqlite|sql\.gz)$/', $file) === 1)
            ->sortByDesc(fn ($file) => File::lastModified($file))
            ->first();

        if ($terbaru === null) {
            $this->error('Tidak ada berkas backup sama sekali.');
            \Log::error('Pemeriksaan backup: tidak ada berkas backup.');

            return self::FAILURE;
        }

        $waktu = \Carbon\Carbon::createFromTimestamp(File::lastModified($terbaru));
        $ukuran = File::size($terbaru);

        if ($waktu->lt($batas)) {
            $this->error(sprintf(
                'Backup terbaru sudah basi: %s (usia %d jam, batas %d jam).',
                basename($terbaru),
                $waktu->diffInHours(now()),
                $maxAge
            ));
            \Log::error('Pemeriksaan backup: backup basi', [
                'file' => basename($terbaru),
                'modified_at' => $waktu->toIso8601String(),
            ]);

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Backup terbaru ok: %s (%s, %.1f MB).',
            basename($terbaru),
            $waktu->toDateTimeString(),
            $ukuran / 1024 / 1024
        ));

        return self::SUCCESS;
    }
}
