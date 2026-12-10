<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jarak antar bagian tabel rapor: Tabel Nilai → Tabel Jumlah Nilai →
 * Tabel Catatan. Ketiganya satu tabel; jarak dibuat oleh baris pemisah
 * tanpa border yang tingginya diatur dari sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('rapor_distribution_settings', 'section_gap')) {
                $table->decimal('section_gap', 4, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            if (Schema::hasColumn('rapor_distribution_settings', 'section_gap')) {
                $table->dropColumn('section_gap');
            }
        });
    }
};
