<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cadangan isi SK Pembagian Tugas.
 *
 * Setiap simpan SK menulis satu baris di sini berisi isian lengkap yang
 * dikirim editor (penugasan, tugas tambahan, jabatan) beserta ringkasannya.
 * Bila data utama rusak atau kosong, isi SK dapat dipulihkan dari cadangan
 * tanpa menebak dari data lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('institution_decree_backups')) {
            return;
        }

        Schema::create('institution_decree_backups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('decree_id')->constrained('institution_decrees')->cascadeOnDelete();
            $table->string('school_id', 191)->nullable();
            $table->foreignUuid('academic_year_id')->nullable()->constrained('academic_years')->nullOnDelete();
            $table->string('source', 40)->default('simpan');
            $table->unsignedInteger('assignments')->default(0);
            $table->unsignedInteger('assignment_rows')->default(0);
            $table->unsignedInteger('tasks')->default(0);
            $table->unsignedInteger('positions')->default(0);
            $table->longText('payload');
            $table->longText('metadata')->nullable();
            $table->longText('snapshot')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['decree_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_decree_backups');
    }
};
