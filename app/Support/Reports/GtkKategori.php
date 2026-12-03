<?php

namespace App\Support\Reports;

/**
 * Memisahkan GTK menjadi Guru dan Tenaga Kependidikan.
 *
 * Di data produksi semua guru tercatat pada jenis_gtk
 * "Tenaga Kependidikan Satuan Pendidikan", jadi jenis GTK saja tidak cukup
 * untuk memisahkan keduanya. Yang menentukan adalah jabatan: jabatan yang
 * memuat kata "guru" dianggap guru, selebihnya tendik.
 */
class GtkKategori
{
    public const GURU = 'guru';

    public const TENDIK = 'tendik';

    /** @var array<int, string> */
    private static array $guruIds = [];

    public static function label(?string $kategori): string
    {
        return $kategori === self::GURU ? 'Guru' : 'Tenaga kependidikan';
    }

    public static function singkat(?string $kategori): string
    {
        return $kategori === self::GURU ? 'Guru' : 'Tendik';
    }

    public static function dariJabatan(?string $jabatan): string
    {
        return $jabatan !== null && stripos($jabatan, 'guru') !== false
            ? self::GURU
            : self::TENDIK;
    }

    /**
     * ID pengguna yang jabatannya menunjukkan guru.
     *
     * Di-cache per proses karena dipakai beberapa query dalam satu request.
     *
     * @return array<int, string>
     */
    public static function guruIds(): array
    {
        if (self::$guruIds !== []) {
            return self::$guruIds;
        }

        self::$guruIds = \App\Models\GtkEmployment::query()
            ->whereRaw("LOWER(COALESCE(jabatan, '')) LIKE ?", ['%guru%'])
            ->distinct()
            ->pluck('user_id')
            ->filter()
            ->values()
            ->all();

        return self::$guruIds;
    }

    public static function reset(): void
    {
        self::$guruIds = [];
    }
}
