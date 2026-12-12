<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama mahrom yang diisi wali saat verifikasi. Dipakai saat konfirmasi untuk
 * memastikan hubungan non-ayah/ibu benar-benar tercatat di data mahrom santri
 * sehingga tautan bisa langsung aktif tanpa validasi sekolah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wali_link_verifications', function (Blueprint $table) {
            $table->string('mahrom_name', 255)->nullable()->after('relationship');
        });
    }

    public function down(): void
    {
        Schema::table('wali_link_verifications', function (Blueprint $table) {
            $table->dropColumn('mahrom_name');
        });
    }
};
