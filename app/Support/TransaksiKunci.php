<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Transaksi database yang sabar saat berkas SQLite sedang dikunci.
 *
 * SQLite mengunci SELURUH berkas saat menulis. Satu request lain (sesi,
 * autosave nilai, backup, skrip) cukup untuk membuat transaksi besar gagal di
 * tengah dengan "database is locked" / "disk I/O error". Transaksi yang batal
 * sudah di-rollback, jadi aman diulang — tetapi tanpa pengulangan, pengguna
 * hanya melihat "data hilang" karena isiannya tidak jadi tersimpan.
 *
 * Pemakaian untuk simpan besar:
 *
 *   TransaksiKunci::jalankan(function () { ... });
 */
class TransaksiKunci
{
    public const PERCOBAAN = 4;

    public static function jalankan(callable $kerja, int $percobaan = self::PERCOBAAN): mixed
    {
        $ke = 0;

        while (true) {
            try {
                return DB::transaction($kerja);
            } catch (\Throwable $e) {
                $ke++;

                if ($ke >= max(1, $percobaan) || ! self::terkunci($e)) {
                    throw $e;
                }

                usleep(500000 * $ke);
            }
        }
    }

    /**
     * Apakah kegagalan berasal dari kunci tulis SQLite (bukan data salah)?
     *
     * Laravel membungkus PDOException, jadi pesan SQLite ditelusuri lewat
     * rantai "previous".
     */
    public static function terkunci(\Throwable $e): bool
    {
        for ($error = $e; $error !== null; $error = $error->getPrevious()) {
            $pesan = $error->getMessage();

            if (str_contains($pesan, 'database is locked')
                || str_contains($pesan, 'database table is locked')
                || str_contains($pesan, 'disk I/O error')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pesan untuk pengguna saat simpan gagal, tanpa membocorkan detail DB.
     */
    public static function pesanGagal(\Throwable $e, string $apa): string
    {
        if (self::terkunci($e)) {
            return 'Data sedang dipakai pengguna lain sehingga penyimpanan tertunda. '
                .'Isian Anda masih ada di halaman ini — tunggu beberapa detik lalu simpan lagi.';
        }

        return 'Gagal '.$apa.'. Isian Anda tidak dikosongkan; periksa kembali lalu simpan lagi.';
    }
}
