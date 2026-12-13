<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Slider Beranda aplikasi mobile (rasio 150:61).
 *
 * Satu baris = satu gambar slide. Kepemilikan ditentukan satuan kerja
 * (work_unit_id): slide sekolah memakai work unit sekolah, slide asrama
 * memakai work unit asrama. school_id/dormitory_id disimpan sebagai turunan
 * agar filter Beranda wali tidak perlu join.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('humas_sliders')) {
            return;
        }

        Schema::create('humas_sliders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('work_unit_id')->nullable()->constrained('work_units')->nullOnDelete();
            $table->foreignUuid('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->foreignUuid('dormitory_id')->nullable()->constrained('dormitories')->nullOnDelete();
            $table->string('title')->nullable();
            $table->string('image_path', 500);
            $table->string('link_url', 500)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'humas_slider_feed_idx');
            $table->index(['school_id', 'status']);
            $table->index(['dormitory_id', 'status']);
            $table->index('work_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('humas_sliders');
    }
};
