<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NR Final boleh ditimpa manual oleh guru (mis. hasil pertimbangan akhir).
 *
 * Selama flag manual aktif, rumus otomatis tidak menimpa angka yang diketik.
 * Mengosongkan isian mengembalikan nilainya ke perhitungan otomatis.
 */
return new class extends Migration
{
    private const TABLES = [
        'admin_nilai_sumatif',
        'admin_nilai_formatif',
        'admin_penghargaan_akademik',
        'tahfidz_gradebook_scores',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'nr_final_manual')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('nr_final_manual')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'nr_final_manual')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('nr_final_manual');
            });
        }
    }
};
