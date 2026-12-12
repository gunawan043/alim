<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Format angka rata-rata pada cetak rapor.
 *
 * Nilai:
 *   0 → dibulatkan (88,4 → 88)
 *   2 → dua angka di belakang koma (88,40)
 *
 * Hanya memengaruhi rata-rata di rapor (angka, predikat, dan nilai akhir yang
 * tersimpan). Nilai per mapel tetap mengikuti pengaturan nilai sekolah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        if (! Schema::hasColumn('rapor_distribution_settings', 'rata_decimals')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->unsignedTinyInteger('rata_decimals')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rapor_distribution_settings')
            && Schema::hasColumn('rapor_distribution_settings', 'rata_decimals')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropColumn('rata_decimals');
            });
        }
    }
};
