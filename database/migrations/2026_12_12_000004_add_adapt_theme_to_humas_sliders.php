<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * adapt_theme: slide yang warnanya otomatis disesuaikan aplikasi mobile
 * dengan tema anak aktif (putra biru, putri ungu-merah muda). Cocok untuk
 * grafis/ilustrasi berwarna netral; foto biasanya dibiarkan apa adanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('humas_sliders') || Schema::hasColumn('humas_sliders', 'adapt_theme')) {
            return;
        }

        Schema::table('humas_sliders', function (Blueprint $table) {
            $table->boolean('adapt_theme')->default(false)->after('link_url');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('humas_sliders', 'adapt_theme')) {
            Schema::table('humas_sliders', function (Blueprint $table) {
                $table->dropColumn('adapt_theme');
            });
        }
    }
};
