<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lebar kolom tabel nilai rapor (persen) dan ukuran font blok predikat.
 *
 * Lebar kolom sebelumnya dikunci di naskah. Dengan kolom ini, tabel nilai,
 * ringkasan, dan catatan mengambil batas yang sama dari satu sumber sehingga
 * garisnya tetap sejajar saat lebar diubah dari modal.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private array $columns = [
        'col_no_width',
        'col_mapel_width',
        'col_kktp_width',
        'col_bobot_width',
        'col_nilai_width',
        'col_jumlah_width',
        'col_ket_width',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            foreach ($this->columns as $column) {
                if (! Schema::hasColumn('rapor_distribution_settings', $column)) {
                    $table->decimal($column, 5, 2)->nullable();
                }
            }

            if (! Schema::hasColumn('rapor_distribution_settings', 'predikat_font_size')) {
                $table->decimal('predikat_font_size', 4, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('rapor_distribution_settings')) {
            return;
        }

        Schema::table('rapor_distribution_settings', function (Blueprint $table) {
            foreach ([...$this->columns, 'predikat_font_size'] as $column) {
                if (Schema::hasColumn('rapor_distribution_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
