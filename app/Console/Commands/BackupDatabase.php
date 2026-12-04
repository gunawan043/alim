<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use ZipArchive;

class BackupDatabase extends Command
{
    protected $signature = 'app:backup
                            {--keep=14 : Jumlah backup terbaru yang disimpan}
                            {--with-files : Ikutkan storage/app/public dan storage/app/arsip}
                            {--verify : Verifikasi hasil backup setelah dibuat}';

    protected $description = 'Buat backup database (dan opsional file asrama) dengan checksum.';

    public function handle(): int
    {
        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        $connection = (string) config('database.default');
        $driver = DB::connection($connection)->getDriverName();
        $stamp = now()->format('Ymd_His');
        $base = $directory.'/backup_'.$stamp.'_'.$driver;

        try {
            $file = match ($driver) {
                'mysql', 'mariadb' => $this->backupMysql($connection, $base.'.sql.gz'),
                'pgsql' => $this->backupPgsql($connection, $base.'.sql.gz'),
                'sqlite' => $this->backupSqlite($connection, $base.'.sqlite'),
                default => throw new \RuntimeException('Driver database belum didukung: '.$driver),
            };

            File::put($file.'.sha256', hash_file('sha256', $file).'  '.basename($file).PHP_EOL);
            $this->info('Backup database: '.$file);

            $this->copyOffsite($file);

            if ($this->option('with-files')) {
                $zip = $this->backupFiles($base.'_files.zip');
                if ($zip) {
                    File::put($zip.'.sha256', hash_file('sha256', $zip).'  '.basename($zip).PHP_EOL);
                    $this->info('Backup file: '.$zip);
                }
            }

            if ($this->option('verify')) {
                $this->call('app:backup:verify', ['file' => $file]);
            }

            $this->prune((int) $this->option('keep'));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Scheduler menjalankan command ini di latar belakang dan hanya
            // membaca exit code dari proses Artisan, bukan dari hasil kerja
            // command. Tanpa baris ini, kegagalan (mis. proc_open dimatikan)
            // tidak meninggalkan jejak sama sekali — pernah terjadi 4 Des 2026:
            // backup harian mati berhari-hari sementara jadwal tetap "DONE".
            \Log::error('Backup database gagal', [
                'driver' => $driver,
                'message' => $e->getMessage(),
            ]);
            $this->error('Backup gagal: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    private function backupMysql(string $connection, string $target): string
    {
        $cfg = config('database.connections.'.$connection);
        // Opsi file sementara: kata sandi tidak pernah masuk argumen proses
        // (terlihat lewat `ps`) maupun nilai DEBUG=1/2 yang membuat MySQL
        // mencetak SET PASSWORD ke stderr.
        // Nama diberi akhiran `.cnf` karena MySQL/MariaDB MENGHENTIKAN proses bila
        // opsi `--defaults-extra-file` tidak berakhiran `.cnf`; dengan `tempnam` biasa
        // (tanpa akhiran) backup akan selalu gagal.
        $defaults = tempnam(sys_get_temp_dir(), 'alim-my');
        $cnf = $defaults;

        try {
            $cnf = $defaults.'.cnf';
            if (! rename($defaults, $cnf)) {
                throw new \RuntimeException('Tidak dapat menyiapkan berkas opsi mysqldump.');
            }

            file_put_contents($cnf, sprintf(
                "[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n",
                str_replace(["\n", "\r"], '', (string) ($cfg['username'] ?? '')),
                str_replace(["\n", "\r"], '', (string) ($cfg['password'] ?? '')),
                str_replace(["\n", "\r"], '', (string) ($cfg['host'] ?? '127.0.0.1')),
                str_replace(["\n", "\r"], '', (string) ($cfg['port'] ?? '3306')),
            ));
            chmod($cnf, 0600);

            $command = sprintf(
                'mysqldump --defaults-extra-file=%s --single-transaction --quick --routines --triggers --default-character-set=utf8mb4 %s',
                escapeshellarg($cnf),
                escapeshellarg((string) ($cfg['database'] ?? '')),
            );

            $tmp = $target.'.tmp';
            $result = Process::timeout(900)->run($command.' > '.escapeshellarg($tmp));
        } finally {
            // Selalu dihapus: sukses, gagal, maupun exception (`finally`).
            File::delete($cnf);
            File::delete($defaults);
        }

        if (! $result->successful()) {
            File::delete($tmp);
            throw new \RuntimeException(trim($result->errorOutput()) ?: 'mysqldump gagal.');
        }

        $gzip = Process::timeout(300)->run('gzip -c '.escapeshellarg($tmp).' > '.escapeshellarg($target));
        File::delete($tmp);

        if (! $gzip->successful()) {
            throw new \RuntimeException(trim($gzip->errorOutput()) ?: 'Kompresi backup gagal.');
        }

        return $target;
    }

    private function backupPgsql(string $connection, string $target): string
    {
        $cfg = config('database.connections.'.$connection);
        // Kata sandi lewat berkas sementara 0600 (PGPASSFILE), bukan nilai PGPASSWORD:
        // nilai env proses dapat terbaca proses lain milik user yang sama.
        $passfile = tempnam(sys_get_temp_dir(), 'alim-pg');

        try {
            file_put_contents($passfile, sprintf(
                "%s:%s:%s:%s:%s\n",
                str_replace([':', "\n", "\r"], '', (string) ($cfg['host'] ?? '127.0.0.1')),
                str_replace([':', "\n", "\r"], '', (string) ($cfg['port'] ?? '5432')),
                str_replace([':', "\n", "\r"], '', (string) ($cfg['database'] ?? '')),
                str_replace([':', "\n", "\r"], '', (string) ($cfg['username'] ?? '')),
                str_replace(["\n", "\r"], '', (string) ($cfg['password'] ?? '')),
            ));
            chmod($passfile, 0600);

            $command = sprintf(
                'pg_dump --host=%s --port=%s --username=%s --no-owner --no-privileges %s',
                escapeshellarg((string) ($cfg['host'] ?? '127.0.0.1')),
                escapeshellarg((string) ($cfg['port'] ?? '5432')),
                escapeshellarg((string) ($cfg['username'] ?? '')),
                escapeshellarg((string) ($cfg['database'] ?? '')),
            );

            $tmp = $target.'.tmp';
            $result = Process::timeout(900)
                ->env(['PGPASSFILE' => $passfile])
                ->run($command.' > '.escapeshellarg($tmp));
        } finally {
            File::delete($passfile);
        }

        if (! $result->successful()) {
            File::delete($tmp);
            throw new \RuntimeException(trim($result->errorOutput()) ?: 'pg_dump gagal.');
        }

        $gzip = Process::timeout(300)->run('gzip -c '.escapeshellarg($tmp).' > '.escapeshellarg($target));
        File::delete($tmp);

        if (! $gzip->successful()) {
            throw new \RuntimeException(trim($gzip->errorOutput()) ?: 'Kompresi backup gagal.');
        }

        return $target;
    }

    private function backupSqlite(string $connection, string $target): string
    {
        $database = (string) config('database.connections.'.$connection.'.database');

        if ($database === '' || $database === ':memory:' || ! is_file($database)) {
            throw new \RuntimeException('File SQLite tidak ditemukan: '.$database);
        }

        // Salinan berkas biasa bisa menangkap database di tengah penulisan
        // (isi tidak konsisten) dan berbagi kunci tulis dengan web. `sqlite3
        // .backup` memakai backup API sehingga snapshot konsisten tanpa
        // menghentikan pengguna.
        try {
            $this->salinLewatBackupApi($database, $target);

            return $target;
        } catch (\Throwable $e) {
            @unlink($target);
            throw new \RuntimeException('Backup SQLite gagal: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * Snapshot SQLite lewat `VACUUM INTO` (SQLite >= 3.27).
     *
     * Tidak memakai CLI `sqlite3` lewat Process karena hosting bersama
     * menonaktifkan `proc_open` (Hostinger php83) sehingga backup harian
     * berhenti total sejak 2026-12-04. `SQLite3::backup()` tidak dipakai:
     * di PHP 8.3 dan 8.5 ia mengembalikan true tetapi menghasilkan berkas
     * kosong. `VACUUM INTO` menulis salinan konsisten ke berkas baru tanpa
     * mengganggu pembaca/penulis yang sedang berjalan.
     */
    private function salinLewatBackupApi(string $database, string $target): void
    {
        if (is_file($target)) {
            @unlink($target);
        }

        $db = new \SQLite3($database);
        $db->busyTimeout(30000);

        try {
            // Nama berkas dikutip tunggal; sisipkan kutip ganda bila ada.
            $quoted = str_replace("'", "''", $target);
            if (! $db->exec("VACUUM INTO '".$quoted."'")) {
                throw new \RuntimeException('VACUUM INTO gagal: '.$db->lastErrorMsg());
            }
        } finally {
            $db->close();
        }

        clearstatcache(true, $target);

        if (! is_file($target) || filesize($target) === 0) {
            throw new \RuntimeException('Berkas snapshot kosong: '.$target);
        }

        // Pastikan salinan bisa dibaca dan bukan berkas rusak.
        $check = new \SQLite3($target, SQLITE3_OPEN_READONLY);
        try {
            $hasil = $check->querySingle('PRAGMA integrity_check');
            if ($hasil !== 'ok') {
                throw new \RuntimeException('Snapshot rusak: '.$hasil);
            }
        } finally {
            $check->close();
        }
    }

    private function backupFiles(string $target): ?string
    {
        $sources = array_filter([
            storage_path('app/public'),
            storage_path('app/arsip'),
        ], 'is_dir');

        if ($sources === []) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Tidak dapat membuat arsip file backup.');
        }

        foreach ($sources as $source) {
            $baseName = basename($source);
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $relative = $baseName.'/'.ltrim(str_replace($source, '', $file->getPathname()), DIRECTORY_SEPARATOR);
                $zip->addFile($file->getPathname(), $relative);
            }
        }

        $zip->close();

        return $target;
    }

    private function copyOffsite(string $file): void
    {
        $offsite = trim((string) config('backup.offsite_path'));

        if ($offsite === '') {
            return;
        }

        try {
            File::ensureDirectoryExists($offsite);
            File::copy($file, rtrim($offsite, '/').'/'.basename($file));
            if (is_file($file.'.sha256')) {
                File::copy($file.'.sha256', rtrim($offsite, '/').'/'.basename($file).'.sha256');
            }
            $this->info('Salinan offsite: '.$offsite);
        } catch (\Throwable $e) {
            \Log::error('Backup offsite gagal: '.$e->getMessage());
            $this->warn('Backup lokal berhasil, tetapi salinan offsite gagal: '.$e->getMessage());
        }
    }

    private function prune(int $keep): void
    {
        $keep = max(1, $keep);
        // Backup lama dipisah per jenis: yang dihitung sebagai jatah hanya
        // ".sqlite"/".sql.gz". Ikutannya (.sha256, _files.zip) dihapus bersama
        // berkas induknya dan tidak memakan jatah.
        $files = collect(File::glob(storage_path('app/backups').'/backup_*'))
            ->filter(fn ($file) => preg_match('/\.(sqlite|sql\.gz)$/', $file) === 1)
            ->sortByDesc(fn ($file) => File::lastModified($file))
            ->values();

        foreach ($files->slice($keep) as $file) {
            File::delete($file, $file.'.sha256', preg_replace('/\.(sqlite|sql\.gz)$/', '_files.zip', $file));
        }
    }
}
