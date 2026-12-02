<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom pembanding jeda pengiriman WhatsApp.
 *
 * `channel` membedakan jalur (wa/email/push) saat rekap, dan `gap_seconds`
 * mencatat jeda yang benar-benar ditunggu untuk pesan itu — dasar kalimat
 * "pengaturan saat ini menahan X menit" di halaman pengaturan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wa_message_logs')) {
            return;
        }

        Schema::table('wa_message_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('wa_message_logs', 'channel')) {
                $table->string('channel', 20)->nullable()->after('provider_message_id');
            }

            if (! Schema::hasColumn('wa_message_logs', 'gap_seconds')) {
                $table->unsignedSmallInteger('gap_seconds')->nullable()->after('channel');
            }
        });
    }

    public function down(): void
    {
        // Kolom pembanding sengaja dibiarkan: riwayat lama tetap bisa direkap.
    }
};
