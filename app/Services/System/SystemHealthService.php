<?php

declare(strict_types=1);

namespace App\Services\System;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemeriksaan kesehatan sistem untuk Konsol Sistem.
 *
 * Setiap metrik dibungkus sendiri-sendiri: satu sumber yang gagal (driver
 * database lain, tabel belum dimigrasi, disk tidak terbaca) tidak boleh
 * membuat halaman monitoring ikut gagal.
 */
class SystemHealthService
{
    /** Antrean dianggap macet bila job tertua menunggu selama ini (menit). */
    public const QUEUE_STALE_MINUTES = 15;

    public const DISK_WARNING_PERCENT = 20;

    public const DISK_DANGER_PERCENT = 10;

    /**
     * Ringkasan angka untuk kartu monitoring.
     *
     * @return array<string, mixed>
     */
    public function metrics(): array
    {
        $database = $this->databaseInfo();
        $logPath = storage_path('logs/laravel.log');
        $disk = $this->diskInfo();

        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'debug_mode' => (bool) config('app.debug'),
            'timezone' => config('app.timezone'),
            'db_driver' => $database['driver'],
            'db_database' => $database['name'],
            'db_tables' => $database['tables'],
            'db_size_mb' => $database['size_mb'],
            'cache_driver' => config('cache.default'),
            'session_driver' => config('session.driver'),
            'queue_driver' => config('queue.default'),
            'jobs_pending' => $this->safeCount('jobs'),
            'jobs_failed' => $this->safeCount('failed_jobs'),
            'sessions_active' => $this->safeCount('sessions'),
            'log_size_kb' => is_file($logPath) ? round(filesize($logPath) / 1024, 1) : 0,
            'log_modified' => is_file($logPath) ? date('d M Y H:i', (int) filemtime($logPath)) : null,
            'disk_total_gb' => $disk['total_gb'],
            'disk_free_gb' => $disk['free_gb'],
        ];
    }

    /**
     * Daftar pemeriksaan dengan status ok / warning / danger / info.
     *
     * @return list<array{key: string, label: string, status: string, detail: string}>
     */
    public function checks(): array
    {
        return [
            $this->checkDatabase(),
            $this->checkCache(),
            $this->checkStorage(),
            $this->checkQueue(),
            $this->checkFailedJobs(),
            $this->checkDisk(),
            $this->checkDebugMode(),
            $this->checkAppKey(),
            $this->checkHttps(),
        ];
    }

    /**
     * Status keseluruhan: status terburuk di antara semua pemeriksaan.
     *
     * @param  list<array{status: string}>  $checks
     */
    public function overall(array $checks): string
    {
        $rank = ['ok' => 0, 'info' => 0, 'warning' => 1, 'danger' => 2];
        $worst = 'ok';

        foreach ($checks as $check) {
            if (($rank[$check['status']] ?? 0) > $rank[$worst]) {
                $worst = $check['status'];
            }
        }

        return $worst;
    }

    /**
     * Aktivitas per hari selama $days hari terakhir (dari activity_log).
     *
     * @return array{labels: list<string>, data: list<int>}
     */
    public function dailyActivity(int $days = 7): array
    {
        $labels = [];
        $data = [];
        $hasTable = $this->hasTable('activity_log');

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $labels[] = $day->translatedFormat('d M');
            $data[] = $hasTable
                ? $this->guard(fn () => DB::table('activity_log')->whereDate('created_at', $day->toDateString())->count(), 0)
                : 0;
        }

        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * @return Collection<int, object>
     */
    public function recentFailedJobs(int $limit = 5)
    {
        if (! $this->hasTable('failed_jobs')) {
            return collect();
        }

        return $this->guard(
            fn () => DB::table('failed_jobs')->orderByDesc('failed_at')->limit($limit)->get(['id', 'queue', 'failed_at']),
            collect()
        );
    }

    /**
     * @return array{driver: string, name: string, tables: int|null, size_mb: float|null}
     */
    public function databaseInfo(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $name = (string) $connection->getDatabaseName();

        [$tables, $size] = match ($driver) {
            'mysql', 'mariadb' => [
                $this->guard(fn () => DB::table('information_schema.tables')->where('table_schema', $name)->count()),
                $this->guard(fn () => round((float) DB::table('information_schema.tables')
                    ->where('table_schema', $name)
                    ->sum(DB::raw('data_length + index_length')) / 1048576, 2)),
            ],
            'sqlite' => [
                $this->guard(fn () => count(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))),
                $this->guard(fn () => is_file($name) ? round(filesize($name) / 1048576, 2) : null),
            ],
            'pgsql' => [
                $this->guard(fn () => DB::table('information_schema.tables')->where('table_schema', 'public')->count()),
                $this->guard(fn () => round((float) (DB::selectOne('select pg_database_size(current_database()) as size')->size ?? 0) / 1048576, 2)),
            ],
            default => [null, null],
        };

        return [
            'driver' => $driver,
            'name' => $driver === 'sqlite' ? basename($name) : $name,
            'tables' => $tables,
            'size_mb' => $size,
        ];
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkDatabase(): array
    {
        try {
            DB::select('select 1');

            return $this->result('database', 'Koneksi database', 'ok', 'Terhubung ('.DB::connection()->getDriverName().').');
        } catch (Throwable $e) {
            Log::warning('Health check database gagal', ['error' => $e->getMessage()]);

            return $this->result('database', 'Koneksi database', 'danger', 'Database tidak dapat dihubungi.');
        }
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkCache(): array
    {
        $key = 'health-check:'.Str::random(12);

        try {
            Cache::put($key, 'ok', 30);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);
        } catch (Throwable $e) {
            Log::warning('Health check cache gagal', ['error' => $e->getMessage()]);
            $ok = false;
        }

        return $ok
            ? $this->result('cache', 'Cache', 'ok', 'Tulis & baca berhasil ('.config('cache.default').').')
            : $this->result('cache', 'Cache', 'danger', 'Cache tidak dapat ditulis atau dibaca ('.config('cache.default').').');
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkStorage(): array
    {
        $paths = [
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];

        $notWritable = array_keys(array_filter($paths, fn (string $path) => ! is_dir($path) || ! is_writable($path)));

        return $notWritable === []
            ? $this->result('storage', 'Folder penyimpanan', 'ok', 'storage dan bootstrap/cache dapat ditulis.')
            : $this->result('storage', 'Folder penyimpanan', 'danger', 'Tidak dapat ditulis: '.implode(', ', $notWritable).'.');
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkQueue(): array
    {
        $driver = (string) config('queue.default');

        if ($driver === 'sync') {
            return $this->result('queue', 'Antrean job', 'info', 'Driver sync: job dijalankan langsung, tanpa worker.');
        }

        if ($driver !== 'database' || ! $this->hasTable('jobs')) {
            return $this->result('queue', 'Antrean job', 'info', "Driver {$driver}: umur antrean tidak dapat diperiksa dari sini.");
        }

        $pending = $this->safeCount('jobs') ?? 0;
        $oldest = $this->guard(fn () => DB::table('jobs')->whereNull('reserved_at')->min('available_at'));

        if ($pending === 0 || $oldest === null) {
            return $this->result('queue', 'Antrean job', 'ok', 'Tidak ada job yang menunggu.');
        }

        $waitMinutes = (int) floor(max(0, now()->timestamp - (int) $oldest) / 60);

        if ($waitMinutes >= self::QUEUE_STALE_MINUTES) {
            return $this->result('queue', 'Antrean job', 'warning',
                "{$pending} job menunggu; yang tertua sudah {$waitMinutes} menit. Periksa apakah queue worker berjalan.");
        }

        return $this->result('queue', 'Antrean job', 'ok', "{$pending} job menunggu; tertua {$waitMinutes} menit.");
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkFailedJobs(): array
    {
        if (! $this->hasTable('failed_jobs')) {
            return $this->result('failed_jobs', 'Job gagal 24 jam', 'info', 'Tabel failed_jobs belum ada.');
        }

        $count = (int) $this->guard(fn () => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count(), 0);

        return $count === 0
            ? $this->result('failed_jobs', 'Job gagal 24 jam', 'ok', 'Tidak ada job gagal dalam 24 jam terakhir.')
            : $this->result('failed_jobs', 'Job gagal 24 jam', 'warning', "{$count} job gagal dalam 24 jam terakhir.");
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkDisk(): array
    {
        $disk = $this->diskInfo();

        if ($disk['free_percent'] === null) {
            return $this->result('disk', 'Ruang disk', 'info', 'Ruang disk tidak dapat dibaca.');
        }

        $detail = "{$disk['free_gb']} GB tersisa dari {$disk['total_gb']} GB ({$disk['free_percent']}%).";
        $status = match (true) {
            $disk['free_percent'] < self::DISK_DANGER_PERCENT => 'danger',
            $disk['free_percent'] < self::DISK_WARNING_PERCENT => 'warning',
            default => 'ok',
        };

        return $this->result('disk', 'Ruang disk', $status, $detail);
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkDebugMode(): array
    {
        $debug = (bool) config('app.debug');

        if ($debug && app()->environment('production')) {
            return $this->result('debug', 'Mode debug', 'danger', 'APP_DEBUG aktif di produksi: pesan galat bisa membocorkan konfigurasi.');
        }

        return $this->result('debug', 'Mode debug', $debug ? 'info' : 'ok', $debug ? 'Aktif (bukan produksi).' : 'Nonaktif.');
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkAppKey(): array
    {
        return filled(config('app.key'))
            ? $this->result('app_key', 'APP_KEY', 'ok', 'Sudah diatur.')
            : $this->result('app_key', 'APP_KEY', 'danger', 'APP_KEY kosong: sesi dan enkripsi tidak aman.');
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function checkHttps(): array
    {
        $url = (string) config('app.url');

        if (! app()->environment('production')) {
            return $this->result('https', 'HTTPS', 'info', 'Bukan produksi.');
        }

        return str_starts_with($url, 'https://')
            ? $this->result('https', 'HTTPS', 'ok', 'APP_URL memakai HTTPS.')
            : $this->result('https', 'HTTPS', 'warning', 'APP_URL produksi tidak memakai HTTPS.');
    }

    /**
     * @return array{total_gb: float|null, free_gb: float|null, free_percent: float|null}
     */
    private function diskInfo(): array
    {
        $total = $this->guard(fn () => disk_total_space(base_path()) ?: null);
        $free = $this->guard(fn () => disk_free_space(base_path()) ?: null);

        if (! $total || $free === null) {
            return ['total_gb' => null, 'free_gb' => null, 'free_percent' => null];
        }

        return [
            'total_gb' => round($total / 1073741824, 1),
            'free_gb' => round($free / 1073741824, 1),
            'free_percent' => round($free / $total * 100, 1),
        ];
    }

    private function safeCount(string $table): ?int
    {
        if (! $this->hasTable($table)) {
            return null;
        }

        return $this->guard(fn () => DB::table($table)->count());
    }

    private function hasTable(string $table): bool
    {
        return (bool) $this->guard(fn () => Schema::hasTable($table), false);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|mixed
     */
    private function guard(callable $callback, mixed $fallback = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            Log::debug('Metrik kesehatan sistem gagal dibaca', ['error' => $e->getMessage()]);

            return $fallback;
        }
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function result(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }
}
