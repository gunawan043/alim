<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pilihan nama rombel pada rapor berbahasa Arab.
 *
 * Nilai:
 *   false → nama Latin apa adanya ("10A") — perilaku lama
 *   true  → nama Arab ("الصف العاشر أ")
 *
 * Satu pengaturan per sekolah per semester (bukan per varian dokumen) agar
 * nama rombel konsisten di seluruh rapor Arab sekolah tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        if (! Schema::hasColumn('rapor_distribution_settings', 'class_name_arabic')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->boolean('class_name_arabic')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('rapor_distribution_settings')
            && Schema::hasColumn('rapor_distribution_settings', 'class_name_arabic')) {
            Schema::table('rapor_distribution_settings', function (Blueprint $table) {
                $table->dropColumn('class_name_arabic');
            });
        }
    }
};
