<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom rapor tahfidz: nilai rapor STS/SAS, total hafalan, KKM, dan status.
 *
 * Sebelumnya buku nilai tahfidz hanya menampilkan satu angka NR Final.
 * Sejak 30 Nov 2026 kolom itu dipecah menjadi dua angka rapor yang dipakai
 * rapor semesteran:
 *  - rapor_sts = nilai rapor semester ganjil (tanpa SAS)
 *  - rapor_sas = nilai rapor semester genap (SAS ikut)
 * Ditambah total_hafalan (halaman ziyadah lulus), kkm (salinan KKTP mapel
 * saat nilai disimpan), dan status_lulus ('lulus' / 'tidak_lulus').
 *
 * nr_final tetap disimpan agar leger dan rapor yang sudah memakainya tidak
 * berubah perilaku.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tahfidz_gradebook_scores', function (Blueprint $table) {
            if (! Schema::hasColumn('tahfidz_gradebook_scores', 'rapor_sts')) {
                $table->decimal('rapor_sts', 5, 2)->nullable()->after('sts');
            }
            if (! Schema::hasColumn('tahfidz_gradebook_scores', 'rapor_sas')) {
                $table->decimal('rapor_sas', 5, 2)->nullable()->after('rapor_sts');
            }
            if (! Schema::hasColumn('tahfidz_gradebook_scores', 'total_hafalan')) {
                $table->decimal('total_hafalan', 8, 2)->nullable()->after('tikrar');
            }
            if (! Schema::hasColumn('tahfidz_gradebook_scores', 'kkm')) {
                $table->decimal('kkm', 5, 2)->nullable()->after('rapor_sas');
            }
            if (! Schema::hasColumn('tahfidz_gradebook_scores', 'status_lulus')) {
                $table->string('status_lulus', 20)->nullable()->after('kkm');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tahfidz_gradebook_scores', function (Blueprint $table) {
            foreach (['status_lulus', 'kkm', 'total_hafalan', 'rapor_sas', 'rapor_sts'] as $column) {
                if (Schema::hasColumn('tahfidz_gradebook_scores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
