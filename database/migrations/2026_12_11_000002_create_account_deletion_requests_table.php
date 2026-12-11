<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan hapus akun wali (kebijakan Google Play untuk aplikasi yang
 * menyediakan pendaftaran akun).
 *
 * Alur: akun dinonaktifkan saat permintaan dibuat → setelah masa tenggang
 * (scheduled_for) data pribadi akun dianonimkan oleh `accounts:purge-deleted`.
 * Data santri tetap milik sekolah dan tidak ikut dihapus.
 *
 * status: pending → completed | cancelled
 * source: app (aplikasi mobile) | web (halaman /hapus-akun, dikonfirmasi lewat email)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_deletion_requests')) {
            return;
        }

        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->id();
            // Tanpa foreign key: baris tetap ada setelah akun dianonimkan/dihapus.
            $table->uuid('user_id')->index();
            $table->string('source', 10);
            $table->string('status', 12)->default('pending')->index();
            $table->string('reason', 300)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('scheduled_for')->index();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_requests');
    }
};
