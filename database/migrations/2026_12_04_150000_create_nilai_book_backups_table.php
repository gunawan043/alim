<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cadangan nilai per buku nilai guru (TeacherAdminBook).
 *
 * Nilai bisa hilang tanpa satu baris aplikasi yang memanggil delete():
 * FK cascade dari gurus/mapel/rombel/sekolah/tahun ajaran menghapus buku
 * beserta seluruh nilainya, dan penghapusan kolom dinamis (SH/STS/SAS)
 * membuang nilai semua siswa. Tabel ini menyimpan isi buku sebelum dan
 * sesudah setiap perubahan sehingga bisa dikembalikan persis.
 *
 * Sengaja TANPA foreign key ke teacher_admin_books: cadangan harus tetap
 * terbaca walaupun bukunya sudah terhapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nilai_book_backups')) {
            return;
        }

        Schema::create('nilai_book_backups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('admin_book_id')->nullable();
            $table->string('school_id', 191)->nullable();
            $table->uuid('academic_year_id')->nullable();
            $table->string('source', 40)->default('setelah-perubahan');
            $table->unsignedInteger('students')->default(0);
            $table->unsignedInteger('sumatif_rows')->default(0);
            $table->unsignedInteger('formatif_rows')->default(0);
            $table->unsignedInteger('tahfidz_rows')->default(0);
            $table->string('context_key', 191)->nullable();
            $table->longText('payload');
            $table->longText('metadata')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['admin_book_id', 'created_at']);
            $table->index('school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nilai_book_backups');
    }
};
