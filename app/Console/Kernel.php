<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // AUTO-CLOSE LOWONGAN EXPIRED

        // Setiap jam cek dan tutup lowongan expired
        \App\Support\ScheduledReport::emailIfConfigured(
            $schedule->command('recruitment:close-expired-jobs --days=0')
                ->hourly()
                ->withoutOverlapping()
                ->runInBackground()
        );

        // Setiap jam 23:55, tutup lowongan yang expired hari ini
        $schedule->command('recruitment:close-expired-jobs --days=0')
            ->dailyAt('23:55')
            ->withoutOverlapping()
            ->runInBackground();

        // REMINDER LOWONGAN

        // Reminder H-7 setiap jam 9 pagi
        $schedule->command('recruitment:send-expiry-reminder --days=7')
            ->dailyAt('09:00')
            ->withoutOverlapping();

        // Reminder H-3 setiap jam 10 pagi
        $schedule->command('recruitment:send-expiry-reminder --days=3')
            ->dailyAt('10:00')
            ->withoutOverlapping();

        // Reminder H-1 setiap jam 11 pagi dan 4 sore
        $schedule->command('recruitment:send-expiry-reminder --days=1')
            ->dailyAt('11:00')
            ->withoutOverlapping();

        $schedule->command('recruitment:send-expiry-reminder --days=1')
            ->dailyAt('16:00')
            ->withoutOverlapping();

        // UPDATE KUOTA

        // Update kuota terisi setiap 6 jam
        $schedule->command('recruitment:update-filled-quotas')
            ->everySixHours()
            ->withoutOverlapping()
            ->runInBackground();

        // REPORT GENERATION

        // Generate report harian setiap jam 1 pagi
        $schedule->command('recruitment:generate-report daily')
            ->dailyAt('01:00')
            ->withoutOverlapping();

        // Generate report mingguan setiap Senin jam 2 pagi
        $schedule->command('recruitment:generate-report weekly')
            ->weeklyOn(1, '02:00')
            ->withoutOverlapping();

        // Generate report bulanan setiap tanggal 1 jam 3 pagi
        $schedule->command('recruitment:generate-report monthly')
            ->monthlyOn(1, '03:00')
            ->withoutOverlapping();

        // CLEANUP

        // Hapus report lama > 3 bulan
        $schedule->command('recruitment:cleanup-reports --days=90')
            ->weekly()
            ->withoutOverlapping();

        // TODO REMINDER

        // Cek reminder todo setiap menit (harus dijalankan setiap menit untuk akurasi)
        \App\Support\ScheduledReport::emailIfConfigured(
            $schedule->command('todo:send-reminders')
                ->everyMinute()
                ->withoutOverlapping()
                ->runInBackground()
        );

        // DORMITORY OVERDUE PERMITS
        // Dijadwalkan setiap menit di routes/console.php agar interval
        // pengingat per asrama (Pengaturan Notifikasi) benar-benar dihormati.

        // ARSIP PERIODE

        // Laporan kelengkapan arsip bulanan (pengingat menjelang penutupan periode)
        $schedule->command('arsip:laporan-kelengkapan')
            ->monthlyOn(1, '06:30')
            ->withoutOverlapping()
            ->runInBackground();

        // Pengingat harian: periode yang mendekati/sudah berakhir & belum dikunci.
        $schedule->command('arsip:pengingat-penutupan')
            ->dailyAt('07:00')
            ->withoutOverlapping()
            ->runInBackground();

        // Verifikasi integritas berkas arsip (hash) setiap Senin dini hari.
        $schedule->command('arsip:verifikasi-dokumen')
            ->weeklyOn(1, '03:00')
            ->withoutOverlapping()
            ->runInBackground();

        // Pengingat backup database + folder arsip setiap Senin pagi.
        $schedule->command('arsip:pengingat-backup --notify')
            ->weeklyOn(1, '07:30')
            ->withoutOverlapping()
            ->runInBackground();

        // Backup database + file asrama otomatis setiap dini hari.
        \App\Support\ScheduledReport::emailIfConfigured(
            $schedule->command('app:backup --keep=14 --with-files --verify')
                ->dailyAt('02:15')
                ->withoutOverlapping()
                ->runInBackground()
        );

        // Backup yang gagal tidak membuat jadwal gagal, jadi periksa
        // kesegaran berkas terbaru secara terpisah (4 Des 2026 backup mati
        // berhari-hari tanpa peringatan karena proc_open dinonaktifkan).
        \App\Support\ScheduledReport::emailIfConfigured(
            $schedule->command('app:backup:check --max-age-hours=30')
                ->dailyAt('06:30')
                ->withoutOverlapping()
        );

        // Retensi PDP data asrama: anonimkan data lama & bersihkan audit QR.
        $schedule->command('dormitory:purge-retention')
            ->monthlyOn(1, '03:30')
            ->withoutOverlapping()
            ->runInBackground();

        // AUDIT PERIODE NILAI
        // Setiap Senin pagi: laporkan buku dengan semester tidak sesuai,
        // konteks buku ganda, atau semester SK yang berbeda dari TA aktif.
        // Email hanya terkirim bila ada temuan (command keluar dengan status gagal).
        \App\Support\ScheduledReport::emailIfConfigured(
            $schedule->command('akademik:audit-periode --alert')
                ->weeklyOn(1, '06:45')
                ->withoutOverlapping()
                ->runInBackground()
        );

        // Pengingat operasional Sarpras: kebersihan, program, perawatan, perbaikan.
        $schedule->command('sarpras:send-reminders')
            ->dailyAt('07:15')
            ->withoutOverlapping()
            ->runInBackground();

        // ASSET INTELLIGENCE
        $schedule->command('sarpras:repair-vs-replace --all')
            ->dailyAt('02:30')
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('sarpras:recompute-health')
            ->dailyAt('01:30')
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('sarpras:repair-vs-replace --all')
            ->weeklyOn(0, '03:00')
            ->withoutOverlapping();

        // UKS AUTO IMMUNIZATION
        // Jalankan setiap hari jam 2 pagi — buat jadwal imunisasi berdasarkan usia siswa
        $schedule->command('uks:auto-immunization')
            ->dailyAt('02:00')
            ->withoutOverlapping()
            ->runInBackground();

        // KEGIATAN ASRAMA RUTIN
        // Setiap hari 00:05 bentuk sesi presensi dari jadwal rutin (7 hari ke depan).
        $schedule->command('dormitory:generate-activities --days=7')
            ->dailyAt('00:05')
            ->withoutOverlapping();

        // PENGINGAT MONITORING TAHFIDZ
        // Setoran pending dan santri tanpa setoran terverifikasi.
        $schedule->command('tahfidz:send-monitoring-reminders --days=7')
            ->dailyAt('07:15')
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command('tahfidz:send-intervention-reminders')
            ->dailyAt('07:20')
            ->withoutOverlapping()
            ->runInBackground();

        // HAPUS AKUN WALI: anonimkan akun yang masa tenggang 30 harinya lewat.
        $schedule->command('accounts:purge-deleted')
            ->dailyAt('02:30')
            ->withoutOverlapping();

        // Bersihkan OTP reset password yang kedaluwarsa/terpakai.
        $schedule->command('password-otps:cleanup')
            ->hourly()
            ->withoutOverlapping();

        // PENGINGAT JAM PELAJARAN (GURU)
        // Setiap menit: kirim notifikasi ±5 menit sebelum jam mengajar dimulai.
        $schedule->command('alim:notify-lesson-reminders --minutes=5')
            ->everyMinute()
            ->withoutOverlapping();

        // Notifikasi saat jam pelajaran selesai, untuk guru yang belum scan keluar.
        $schedule->command('alim:notify-lesson-ended')
            ->everyMinute()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
