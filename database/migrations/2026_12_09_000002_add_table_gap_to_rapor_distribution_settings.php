<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satu jarak untuk semua blok setelah tabel nilai rapor: tabel nilai →
 * ringkasan → catatan/kehadiran → tanda tangan.
 *
 * Sebelumnya jarak diatur terpisah (table_to_attendance_gap dan
 * attendance_to_bottom_gap). Kolom baru ini menjadi nilai utama; nilai lama
 * tetap dibaca sebagai cadangan agar rapor yang sudah diatur tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('rapor_distribution_settings', 'table_gap')) {
                $table->decimal('table_gap', 4, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            if (Schema::hasColumn('rapor_distribution_settings', 'table_gap')) {
                $table->dropColumn('table_gap');
            }
        });
    }
};
