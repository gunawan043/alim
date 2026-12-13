<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Topik notifikasi per pengguna dari aplikasi wali (pengumuman, perizinan,
 * akademik, ...). Null = semua topik aktif.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('notification_preferences', 'topics')) {
            return;
        }

        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->json('topics')->nullable()->after('late_notification');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('notification_preferences', 'topics')) {
            Schema::table('notification_preferences', function (Blueprint $table) {
                $table->dropColumn('topics');
            });
        }
    }
};
