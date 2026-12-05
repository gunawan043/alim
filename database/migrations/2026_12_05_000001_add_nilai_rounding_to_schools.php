<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan pembulatan nilai per SATUAN PENDIDIKAN (sekolah).
 *
 * Satu nilai berlaku untuk semua rombel dan semua periode di sekolah itu.
 * Nilai: decimal (tetap koma), nearest (terdekat), up (ke atas).
 * Default decimal agar angka koma yang sudah ada tidak hilang tanpa disengaja.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('schools')
            || Schema::hasColumn('schools', 'nilai_rounding')) {
            return;
        }

        Schema::table('schools', function (Blueprint $table) {
            $table->string('nilai_rounding', 16)
                ->default('nearest')
                ->after('is_active')
                ->comment('Pembulatan nilai: decimal | nearest | up');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('schools')
            || ! Schema::hasColumn('schools', 'nilai_rounding')) {
            return;
        }

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('nilai_rounding');
        });
    }
};
