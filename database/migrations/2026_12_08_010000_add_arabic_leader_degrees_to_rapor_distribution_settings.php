<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        if (! Schema::hasColumn('rapor_distribution_settings', 'arabic_leader_with_degrees')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->boolean('arabic_leader_with_degrees')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        if (Schema::hasColumn('rapor_distribution_settings', 'arabic_leader_with_degrees')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropColumn('arabic_leader_with_degrees');
            });
        }
    }
};
