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

        if (! Schema::hasColumn('rapor_distribution_settings', 'show_footer')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->boolean('show_footer')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        if (Schema::hasColumn('rapor_distribution_settings', 'show_footer')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropColumn('show_footer');
            });
        }
    }
};
