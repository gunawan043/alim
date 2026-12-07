<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rapor_distribution_settings')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('rapor_distribution_settings', 'arabic_font')) {
                    $table->string('arabic_font', 20)->nullable();
                }
            });
        }

        if (Schema::hasTable('study_groups')) {
            Schema::table('study_groups', function (Blueprint $table) {
                if (! Schema::hasColumn('study_groups', 'homeroom_name_ar')) {
                    $table->string('homeroom_name_ar', 150)->nullable();
                }
            });
        }

        if (Schema::hasTable('schools')) {
            Schema::table('schools', function (Blueprint $table) {
                if (! Schema::hasColumn('schools', 'principal_name_ar')) {
                    $table->string('principal_name_ar', 150)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rapor_distribution_settings') && Schema::hasColumn('rapor_distribution_settings', 'arabic_font')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropColumn('arabic_font');
            });
        }

        if (Schema::hasTable('study_groups') && Schema::hasColumn('study_groups', 'homeroom_name_ar')) {
            Schema::table('study_groups', function (Blueprint $table) {
                $table->dropColumn('homeroom_name_ar');
            });
        }

        if (Schema::hasTable('schools') && Schema::hasColumn('schools', 'principal_name_ar')) {
            Schema::table('schools', function (Blueprint $table) {
                $table->dropColumn('principal_name_ar');
            });
        }
    }
};
