<?php

namespace App\Support;

use App\Models\RaporDistributionSetting;

/**
 * Lebar kolom tabel nilai rapor (persen) yang diatur dari modal tata letak.
 *
 * Satu sumber untuk tabel nilai, tabel predikat, dan tabel ringkasan, sehingga
 * semua garis vertikal di rapor jatuh di posisi yang sama.
 */
class RaporColumnWidths
{
    /** Urutan kolom dari kiri ke kanan pada naskah rapor. */
    public const COLUMNS = ['no', 'mapel', 'kktp', 'bobot', 'nilai', 'jumlah', 'ket'];

    /**
     * Lebar kolom yang berlaku. Layout lama yang belum punya kunci lebar
     * otomatis memakai nilai bawaan.
     *
     * @param  array<string, mixed>  $layout
     * @return array<string, float>
     */
    public static function resolve(array $layout): array
    {
        $defaults = RaporDistributionSetting::defaultLayout();
        $widths = [];

        foreach (self::COLUMNS as $column) {
            $key = 'col_'.$column.'_width';
            $widths[$column] = round((float) ($layout[$key] ?? $defaults[$key]), 2);
        }

        return $widths;
    }

    /**
     * Batas tepi (persen dari kiri tabel) setelah kolom tertentu.
     * Contoh: edge('kktp') = lebar No + Mapel + KKTP.
     *
     * @param  array<string, float>  $widths
     */
    public static function edge(array $widths, string $column): float
    {
        $total = 0.0;

        foreach (self::COLUMNS as $item) {
            $total += $widths[$item] ?? 0.0;

            if ($item === $column) {
                break;
            }
        }

        return round($total, 2);
    }
}
