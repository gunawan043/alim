<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications_universal', function (Blueprint $table) {
            $table->index(['user_id', 'is_archived', 'deleted_at', 'created_at', 'id'], 'notif_mobile_feed_idx');
            $table->index(['user_id', 'reference_id'], 'notif_mobile_reference_idx');
        });
    }

    public function down(): void
    {
        Schema::table('notifications_universal', function (Blueprint $table) {
            $table->dropIndex('notif_mobile_feed_idx');
            $table->dropIndex('notif_mobile_reference_idx');
        });
    }
};
