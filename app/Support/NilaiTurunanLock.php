<?php

namespace App\Support;

use App\Models\School;

/**
 * Kunci kolom nilai turunan (RSA & NR Murni) per satuan pendidikan.
 *
 * Saat aktif, kedua kolom itu hanya dihitung otomatis dari nilai di
 * sebelahnya dan tidak bisa dikoreksi manual — baik di buku nilai guru
 * (W3) maupun di tab Mapel pada Leger. Nilai yang sudah tersimpan tidak
 * diubah oleh setelan ini; yang ditutup hanya jalur inputnya.
 */
class NilaiTurunanLock
{
    /**
     * Apakah input manual RSA & NR Murni terkunci untuk sekolah ini.
     */
    public static function forSchool(?string $schoolId): bool
    {
        if (! $schoolId) {
            return false;
        }

        return (bool) School::query()
            ->whereKey($schoolId)
            ->value('nilai_turunan_locked');
    }

    /**
     * Simpan setelan kunci untuk satu satuan pendidikan.
     */
    public static function setForSchool(?string $schoolId, bool $locked): void
    {
        if (! $schoolId) {
            return;
        }

        School::query()
            ->whereKey($schoolId)
            ->update(['nilai_turunan_locked' => $locked]);
    }

    /**
     * Label singkat untuk badge/form.
     */
    public static function label(bool $locked): string
    {
        return $locked
            ? 'RSA & NR Murni dikunci (otomatis)'
            : 'RSA & NR Murni bisa dikoreksi manual';
    }
}
