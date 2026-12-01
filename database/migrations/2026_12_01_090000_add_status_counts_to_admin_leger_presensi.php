<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian rekap presensi yang diisi dari halaman Rekap Absensi Semester.
 *
 * Leger hanya mencetak S/I/A (s = hadir + terlambat, i = izin + sakit, a = alpa).
 * Halaman rekap semester meminta Hadir, Terlambat, Izin, Sakit, dan Alpa
 * diisi apa adanya, jadi rinciannya disimpan di sini tanpa menghilangkan
 * kolom S/I/A yang sudah dibaca leger, rapor, dan PDF leger.
 *
 * Kolom baru nullable: baris lama tetap sah dan berarti "belum diisi manual".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_leger_presensi')) {
            return;
        }

        Schema::table('admin_leger_presensi', function (Blueprint $table) {
            foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa'] as $column) {
                if (! Schema::hasColumn('admin_leger_presensi', $column)) {
                    $table->unsignedSmallInteger($column)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_leger_presensi')) {
            return;
        }

        Schema::table('admin_leger_presensi', function (Blueprint $table) {
            foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa'] as $column) {
                if (Schema::hasColumn('admin_leger_presensi', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
