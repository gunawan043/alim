<?php

namespace App\Support;

use App\Models\User;

/**
 * Otorisasi pengelolaan link wali–santri.
 *
 * Tidak ada role baru. Dua tingkat akses:
 * - canManage  : Super Admin/System Admin, atau jabatan mengandung "Tata Usaha"
 *                (Kepala/Admin/Staf TU) — semua sekolah untuk Super Admin.
 * - canValidate: petugas sekolah yang memutuskan pengajuan wali non-mahrom —
 *                TU, Kesiswaan, Waka, Kepala/Wakil Kepala, dan Wali Kelas.
 *                Selalu dibatasi pada satu sekolah (schoolId).
 */
class WaliLinkAccess
{
    /** Jabatan yang boleh memvalidasi pengajuan wali non-mahrom. */
    private const VALIDATOR_JABATAN = [
        'kesiswaan',
        'waka',
        'wakil kepala',
        'kepala satuan pendidikan',
        'kepala sekolah',
    ];

    public static function canManage(User $user): bool
    {
        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        if (! self::hasSatuanPendidikanRole($user)) {
            return false;
        }

        $jabatan = implode(' ', self::candidates($user));

        return $jabatan !== '' && str_contains($jabatan, 'tata usaha');
    }

    /**
     * Boleh melihat dan memvalidasi pengajuan penghubungan wali di sekolahnya.
     */
    public static function canValidate(User $user, ?string $schoolId = null): bool
    {
        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        if (! self::hasSatuanPendidikanRole($user)) {
            return false;
        }

        if ($schoolId !== null && (string) $user->employment?->school_id !== (string) $schoolId) {
            return false;
        }

        if (self::canManage($user)) {
            return true;
        }

        if (UserJabatan::hasAnyLoose($user, self::VALIDATOR_JABATAN)) {
            return true;
        }

        return $user->isHomeroomTeacher();
    }

    private static function hasSatuanPendidikanRole(User $user): bool
    {
        try {
            return $user->hasRole('Satuan Pendidikan');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Semua sumber jabatan/tugas, bukan hanya kepegawaian utama. Kepala TU
     * yang tercatat sebagai tugas tambahan tetap dapat mengelola link wali.
     *
     * @return list<string>
     */
    private static function candidates(User $user): array
    {
        return UserJabatan::candidates($user);
    }
}
