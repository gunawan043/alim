<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan jarak antar blok rapor:
 * - jarak identitas → tabel nilai
 * - jarak tabel nilai → tabel kehadiran/catatan
 * - jarak tabel kehadiran → blok bawah (TTD)
 * - jarak baris tanggal Hijriah–Masehi
 * - jarak tanggal → judul jabatan
 * - lebar kolom nama identitas
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('rapor_distribution_settings', 'ident_to_table_gap')) {
                $table->decimal('ident_to_table_gap', 4, 2)->default(3.00);
            }
            if (! Schema::hasColumn('rapor_distribution_settings', 'table_to_attendance_gap')) {
                $table->decimal('table_to_attendance_gap', 4, 2)->default(4.00);
            }
            if (! Schema::hasColumn('rapor_distribution_settings', 'attendance_to_bottom_gap')) {
                $table->decimal('attendance_to_bottom_gap', 4, 2)->default(5.00);
            }
            if (! Schema::hasColumn('rapor_distribution_settings', 'date_line_gap')) {
                $table->decimal('date_line_gap', 4, 2)->default(-2.00);
            }
            if (! Schema::hasColumn('rapor_distribution_settings', 'date_to_title_gap')) {
                $table->decimal('date_to_title_gap', 4, 2)->default(1.00);
            }
            if (! Schema::hasColumn('rapor_distribution_settings', 'ident_name_width')) {
                $table->decimal('ident_name_width', 4, 2)->default(52.00);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            foreach ([
                'ident_to_table_gap', 'table_to_attendance_gap', 'attendance_to_bottom_gap',
                'date_line_gap', 'date_to_title_gap', 'ident_name_width',
            ] as $column) {
                if (Schema::hasColumn('rapor_distribution_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
