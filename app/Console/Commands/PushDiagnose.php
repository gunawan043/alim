<?php

namespace App\Console\Commands;

use App\Models\NotificationUniversal;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Push\PushNotificationService;
use App\Support\FcmConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnosis notifikasi push aplikasi wali (FCM).
 *
 *   php artisan push:diagnose                 → konfigurasi FCM + antrean
 *   php artisan push:diagnose {email|no_hp}   → + perangkat terdaftar akun itu
 *   php artisan push:diagnose {akun} --send   → kirim push uji langsung (tanpa antrean)
 *
 * Tidak mencetak token perangkat maupun kunci service account.
 */
class PushDiagnose extends Command
{
    protected $signature = 'push:diagnose {account? : Email atau no HP akun} {--send : Kirim push uji langsung}';

    protected $description = 'Periksa konfigurasi FCM, antrean, dan perangkat push sebuah akun';

    public function handle(PushNotificationService $push): int
    {
        $this->line('== Konfigurasi ==');
        $this->line('FCM terkonfigurasi : '.(FcmConfig::isConfigured() ? 'ya' : 'TIDAK'));
        $this->line('FCM project id     : '.(FcmConfig::projectId() ?: '-'));
        $this->line('Setting push       : '.((string) setting('push_notifications', '1') !== '0' ? 'aktif' : 'NONAKTIF'));

        $connection = (string) config('queue.default');
        $this->line('');
        $this->line('== Antrean ==');
        $this->line("QUEUE_CONNECTION   : {$connection}");
        if ($connection === 'database' && Schema::hasTable('jobs')) {
            $pending = DB::table('jobs')->count();
            $oldest = DB::table('jobs')->min('created_at');
            $this->line("Job menunggu       : {$pending}");
            if ($oldest) {
                $age = now()->diffForHumans(Carbon::createFromTimestamp((int) $oldest), true);
                $this->line("Job tertua         : {$age} lalu".($pending > 0 ? '  ← worker mungkin tidak berjalan' : ''));
            }
        }
        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('payload', 'like', '%SendUniversalPush%')->count();
            $this->line("Push gagal (failed): {$failed}");
        }

        $account = $this->argument('account');
        if (! $account) {
            return self::SUCCESS;
        }

        $user = User::query()->where('email', $account)->orWhere('no_hp', $account)->first();
        if (! $user) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $this->line('');
        $this->line('== Perangkat akun #'.$user->id.' ==');
        $devices = UserDevice::query()->where('user_id', $user->id)->latest('updated_at')->get();
        if ($devices->isEmpty()) {
            $this->warn('Belum ada perangkat terdaftar → aplikasi belum mengirim token FCM (izin notifikasi ditolak / gagal registrasi).');
        }
        foreach ($devices as $device) {
            $this->line(sprintf(
                '- %s/%s · token %s · %s · terakhir %s',
                $device->provider,
                $device->platform ?? '-',
                $device->push_token ? 'ada' : 'KOSONG',
                $device->revoked_at ? 'DICABUT '.$device->revoked_at : 'aktif',
                optional($device->last_seen_at ?? $device->updated_at)->toDateTimeString() ?? '-',
            ));
        }

        $recent = NotificationUniversal::query()->where('user_id', $user->id)->latest()->limit(5)->get();
        $this->line('');
        $this->line('== 5 notifikasi terakhir ==');
        foreach ($recent as $n) {
            $this->line(sprintf('- %s · %s · push terkirim: %s', $n->created_at, $n->module ?? '-', $n->is_push_sent ? 'ya' : 'belum'));
        }

        if (! $this->option('send')) {
            return self::SUCCESS;
        }

        $notification = NotificationUniversal::create([
            'user_id' => $user->id,
            'title' => 'Uji notifikasi ALIM',
            'message' => 'Jika pesan ini muncul di HP, notifikasi push sudah berjalan.',
            'module' => 'system',
            'type' => 'info',
            'action' => 'system',
            'priority' => 'high',
        ]);
        $result = $push->sendToUser($user, $notification);
        $this->line('');
        $this->info(sprintf('Hasil uji: terkirim %d, gagal %d, token tidak valid %d, dilewati %d',
            $result['sent'], $result['failed'], $result['invalid'], $result['skipped']));
        if ($result['failed'] > 0) {
            $this->warn('Lihat storage/logs/laravel.log ("FCM push failed") untuk alasan dari Google.');
        }

        return self::SUCCESS;
    }
}
