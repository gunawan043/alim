<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jumlah Hafalan tidak selalu angka — guru bisa menulis "Juz 1–5",
 * "30 surat", atau "Selesai". Kolomnya diubah dari decimal menjadi string.
 *
 * SQLite (produksi) dan MySQL (lokal) sama-sama dipakai, dan `change()`
 * butuh doctrine/dbal yang tidak terpasang, jadi jalurnya dibuat portabel:
 * tambah kolom teks → salin nilai lama → buang kolom lama → ganti nama.
 * Nilai angka yang sudah ada dipertahankan sebagai teks.
 */
return new class extends Migration
{
    private const TABLE = 'admin_nilai_sumatif';

    private const COLUMN = 'jumlah_hafalan';

    private const TEMP = 'jumlah_hafalan_text';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (Schema::hasColumn(self::TABLE, self::TEMP)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string(self::TEMP, 100)->nullable();
        });

        // Salin nilai lama apa adanya. decimal 8,2 tersimpan "42.00";
        // buang nol di belakang koma agar tampil "42", bukan "42.00".
        DB::table(self::TABLE)
            ->whereNotNull(self::COLUMN)
            ->orderBy('id')
            ->each(function ($row) {
                $raw = (string) $row->{self::COLUMN};

                $clean = str_contains($raw, '.')
                    ? rtrim(rtrim($raw, '0'), '.')
                    : $raw;

                DB::table(self::TABLE)
                    ->where('id', $row->id)
                    ->update([self::TEMP => $clean !== '' ? $clean : null]);
            });

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn(self::COLUMN);
        });

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->renameColumn(self::TEMP, self::COLUMN);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (Schema::hasColumn(self::TABLE, self::TEMP)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->decimal(self::TEMP, 8, 2)->nullable();
        });

        // Nilai non-angka tidak bisa kembali ke decimal — hanya angka yang disalin.
        DB::table(self::TABLE)
            ->whereNotNull(self::COLUMN)
            ->orderBy('id')
            ->each(function ($row) {
                $raw = trim((string) $row->{self::COLUMN});

                if ($raw !== '' && is_numeric($raw)) {
                    DB::table(self::TABLE)
                        ->where('id', $row->id)
                        ->update([self::TEMP => (float) $raw]);
                }
            });

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn(self::COLUMN);
        });

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->renameColumn(self::TEMP, self::COLUMN);
        });
    }
};
