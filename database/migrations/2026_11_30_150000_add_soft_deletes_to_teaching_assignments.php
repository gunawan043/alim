<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat penugasan mengajar tidak boleh hilang saat SK dihapus.
 *
 * Tabel di produksi sudah punya `deleted_at`, tetapi migrasi asalnya tidak
 * pernah mencatatnya. Migrasi ini idempoten: kolom hanya ditambahkan bila
 * belum ada, sehingga aman dijalankan di database yang sudah memilikinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('teaching_assignments', 'deleted_at')) {
            Schema::table('teaching_assignments', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        // Kolom sengaja tidak dihapus: di produksi kolom ini sudah ada sejak
        // sebelum migrasi ini, dan membuangnya akan menghapus riwayat arsip.
    }
};
