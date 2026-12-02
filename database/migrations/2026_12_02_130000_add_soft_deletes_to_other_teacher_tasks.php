<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tugas tambahan pada SK tidak boleh hilang permanen.
 *
 * Menu SK lain (dan daftar tugas di luar editor) bisa memegang baris yang sama,
 * dan editor SK dulu menghapus baris yang tidak terlihat di layarnya. Dengan
 * `deleted_at`, penghapusan tetap bisa dipulihkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('other_teacher_tasks', 'deleted_at')) {
            Schema::table('other_teacher_tasks', function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        // Kolom sengaja tidak dihapus agar riwayat yang sudah terhapus lunak
        // tidak ikut terbuang saat migrasi dibatalkan.
    }
};
