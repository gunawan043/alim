<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu konteks (mapel + rombel + tahun ajaran + semester) hanya boleh punya
 * SATU buku nilai.
 *
 * Sebelumnya aturan uniknya per guru, sehingga pergantian guru di SK membuat
 * buku baru dan buku lama dinonaktifkan — nilainya ikut "hilang" dari
 * tampilan. Dengan context_key, SK baru memindahkan kepemilikan buku yang
 * sudah ada, tidak membuat buku kedua.
 *
 * Migrasi ini membuat unik index-nya, jadi hanya boleh dijalankan SETELAH
 * `php artisan books:merge-contexts` menggabungkan buku ganda. Bila masih ada
 * konteks ganda, index tidak dibuat dan perintah itu diarahkan untuk dijalankan
 * lebih dulu — data tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('teacher_admin_books')) {
            return;
        }

        if (! Schema::hasColumn('teacher_admin_books', 'context_key')) {
            Schema::table('teacher_admin_books', function (Blueprint $table) {
                $table->string('context_key', 191)->nullable()->after('semester');
            });
        }

        // Isi context_key untuk baris yang belum punya. Baris yang sudah
        // menggantung (bukan induk hasil penggabungan) dibiarkan kosong.
        DB::table('teacher_admin_books')
            ->whereNull('context_key')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('teacher_admin_books')
                        ->where('id', $row->id)
                        ->update([
                            'context_key' => $row->subject_id.'|'.$row->study_group_id.'|'.$row->academic_year_id.'|'.$row->semester,
                        ]);
                }
            }, 'id');

        $ganda = DB::table('teacher_admin_books')
            ->select('context_key')
            ->whereNotNull('context_key')
            ->groupBy('context_key')
            ->havingRaw('count(*) > 1')
            ->limit(1)
            ->exists();

        if ($ganda) {
            // Sengaja tidak membatalkan migrasi: kolom sudah berguna dan
            // aplikasi mencari buku lewat context_key. Index unik menyusul
            // setelah penggabungan dijalankan.
            return;
        }

        Schema::table('teacher_admin_books', function (Blueprint $table) {
            $table->unique('context_key', 'teacher_admin_books_context_key_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('teacher_admin_books') || ! Schema::hasColumn('teacher_admin_books', 'context_key')) {
            return;
        }

        try {
            Schema::table('teacher_admin_books', function (Blueprint $table) {
                $table->dropUnique('teacher_admin_books_context_key_unique');
            });
        } catch (\Throwable) {
            // Index mungkin belum pernah terpasang (konteks ganda).
        }

        Schema::table('teacher_admin_books', function (Blueprint $table) {
            $table->dropColumn('context_key');
        });
    }
};
