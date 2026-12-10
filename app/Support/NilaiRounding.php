<?php

namespace App\Support;

/**
 * Aturan pembulatan tampilan nilai akademik (leger, rapor, ekspor).
 *
 * Nilai yang tersimpan TIDAK diubah — pembulatan hanya berlaku saat angka
 * ditampilkan dan saat total/rata-rata dihitung dari angka yang tampil, agar
 * kolom Nilai, Jumlah, dan Rata-rata tidak saling bertentangan.
 */
class NilaiRounding
{
    /** Tetap memakai nilai koma (desimal). */
    public const DECIMAL = 'decimal';

    /** Bulatkan ke bilangan bulat terdekat (98,4 → 98; 98,5 → 99). */
    public const NEAREST = 'nearest';

    /** Bulatkan selalu ke atas (98,1 → 99; 98,0 → 98). */
    public const UP = 'up';

    public const OPTIONS = [
        self::DECIMAL => 'Tetap nilai koma (1 desimal)',
        self::NEAREST => 'Bulatkan ke nilai terdekat',
        self::UP => 'Bulatkan ke atas',
    ];

    public static function normalize(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));

        return array_key_exists($mode, self::OPTIONS) ? $mode : self::NEAREST;
    }

    /**
     * Mode pembulatan yang berlaku untuk satu satuan pendidikan.
     * Satu nilai dipakai semua rombel dan semua periode di sekolah itu.
     */
    public static function forSchool(?string $schoolId): string
    {
        if (! $schoolId) {
            return self::NEAREST;
        }

        $mode = \App\Models\School::query()
            ->whereKey($schoolId)
            ->value('nilai_rounding');

        return self::normalize($mode ?: self::NEAREST);
    }

    /**
     * Bulatkan satu nilai sesuai mode. Null tetap null.
     */
    public static function round(?float $value, ?string $mode, int $decimals = 1): ?float
    {
        if ($value === null) {
            return null;
        }

        $decimals = max(0, $decimals);

        return match (self::normalize($mode)) {
            self::NEAREST => (float) self::terdekat($value),
            self::UP => (float) ceil($value),
            default => (float) round($value, $decimals),
        };
    }

    /**
     * Pembulatan terdekat dengan aturan setengah ke ATAS:
     * 88,5 → 89; 88,49 → 88. PHP `round()` bawaan justru membulatkan
     * setengah ke bilangan genap (88,5 → 88), sehingga 0,5 poin bisa
     * hilang dibanding hitungan manual guru.
     */
    public static function terdekat(float $value): int
    {
        return (int) floor($value + 0.5);
    }

    /**
     * Jumlah desimal yang dipakai saat menampilkan nilai.
     */
    public static function decimals(?string $mode, int $decimals = 1): int
    {
        return self::normalize($mode) === self::DECIMAL ? max(0, $decimals) : 0;
    }

    /**
     * Format angka untuk HTML/PDF/Excel dengan aturan yang sama.
     */
    public static function format(?float $value, ?string $mode, int $decimals = 1, string $empty = '—'): string
    {
        $rounded = self::round($value, $mode, $decimals);

        if ($rounded === null) {
            return $empty;
        }

        return number_format($rounded, self::decimals($mode, $decimals), '.', '');
    }

    /**
     * Format angka tanpa nol desimal yang tidak perlu: 100.0 → 100, 98.50 → 98.5.
     * Dipakai untuk hasil kali Nilai × Bobot dan total, bukan untuk nilai mentah.
     */
    public static function formatTrimmed(?float $value, ?string $mode = self::DECIMAL, int $decimals = 1, string $empty = '—'): string
    {
        $text = self::format($value, $mode, $decimals, $empty);

        if ($text === $empty) {
            return $text;
        }

        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '' || $text === '-' ? '0' : $text;
    }

    /**
     * Tag <option> untuk form pengaturan, dengan pilihan aktif terpilih.
     */
    public static function optionsHtml(?string $selected): string
    {
        $selected = self::normalize($selected);
        $html = '';

        foreach (self::OPTIONS as $value => $label) {
            $html .= '<option value="'.e($value).'"'.($value === $selected ? ' selected' : '').'>'.e($label).'</option>';
        }

        return $html;
    }
}
