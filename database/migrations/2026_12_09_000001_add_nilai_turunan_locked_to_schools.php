<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci kolom nilai turunan (RSA & NR Murni) per SATUAN PENDIDIKAN.
 *
 * Saat aktif, nilai RSA dan NR Murni hanya dihitung otomatis dan tidak bisa
 * dikoreksi manual dari buku nilai maupun tab Mapel di Leger. Nilai yang
 * sudah tersimpan tidak diubah — hanya jalur inputnya yang ditutup.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('schools')
            || Schema::hasColumn('schools', 'nilai_turunan_locked')) {
            return;
        }

        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('nilai_turunan_locked')
                ->default(false)
                ->after('nilai_rounding')
                ->comment('Kunci input manual RSA & NR Murni');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('schools')
            || ! Schema::hasColumn('schools', 'nilai_turunan_locked')) {
            return;
        }

        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn('nilai_turunan_locked');
        });
    }
};
