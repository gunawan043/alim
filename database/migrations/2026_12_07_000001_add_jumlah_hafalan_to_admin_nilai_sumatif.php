<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom "Jumlah Hafalan" khusus mapel Hadits — isian bebas guru,
 * tidak ikut rata-rata/peringkat, tampil di buku nilai dan leger.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_nilai_sumatif') || Schema::hasColumn('admin_nilai_sumatif', 'jumlah_hafalan')) {
            return;
        }

        Schema::table('admin_nilai_sumatif', function (Blueprint $table) {
            $table->decimal('jumlah_hafalan', 8, 2)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_nilai_sumatif') || ! Schema::hasColumn('admin_nilai_sumatif', 'jumlah_hafalan')) {
            return;
        }

        Schema::table('admin_nilai_sumatif', function (Blueprint $table) {
            $table->dropColumn('jumlah_hafalan');
        });
    }
};
