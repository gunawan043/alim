<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan tata letak rapor kini bisa diterapkan:
 * - ke SATU KELAS (tingkat/grade level) saja, atau
 * - ke SEMUA KELAS (baris global, grade_level_id = null).
 *
 * Baris lama tetap menjadi pengaturan "semua kelas" sehingga kompatibel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        // Unique lama (school + TA + semester) menghalangi lebih dari satu baris
        // per konteks. Lepas dulu agar tiap kelas bisa punya baris sendiri.
        try {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropUnique('rapor_distribution_unique');
            });
        } catch (\Throwable $e) {
            // Index bisa saja sudah tidak ada (mis. instalasi baru).
        }

        if (! Schema::hasColumn('rapor_distribution_settings', 'grade_level_id')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->foreignUuid('grade_level_id')
                    ->nullable()
                    ->after('semester')
                    ->constrained('grade_levels')
                    ->nullOnDelete();

                $table->unique(
                    ['school_id', 'academic_year_id', 'semester', 'grade_level_id'],
                    'rapor_distribution_scope_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        try {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropUnique('rapor_distribution_scope_unique');
            });
        } catch (\Throwable $e) {
            // Abaikan bila index tidak ada.
        }

        if (Schema::hasColumn('rapor_distribution_settings', 'grade_level_id')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropConstrainedForeignId('grade_level_id');
            });
        }

        try {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->unique(
                    ['school_id', 'academic_year_id', 'semester'],
                    'rapor_distribution_unique'
                );
            });
        } catch (\Throwable $e) {
            // Abaikan bila index sudah ada.
        }
    }
};
