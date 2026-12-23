<?php

namespace App\Support;

use App\Models\School;
use App\Models\User;

/**
 * Siapa yang boleh menerbitkan informasi ke wali/GTK (broadcast, pengumuman,
 * slider Beranda).
 *
 * - Global: Super/System Admin dan Humas Personalia.
 * - Sekolah: hanya pimpinan satuan (kepala/wakil) dan Tata Usaha — sama
 *   dengan menu "Informasi & Broadcast" di sidebar. Role `Satuan Pendidikan`
 *   saja (dimiliki semua guru) TIDAK cukup: broadcast bisa dikirim lewat
 *   WhatsApp ke seluruh wali sekolah.
 */
class BroadcastAccess
{
    private const SCHOOL_PUBLISHER_ROLES = [
        'Kepala Sekolah',
        'Wakil Kepala Sekolah',
        'Tata Usaha',
        'Admin Tata Usaha',
    ];

    private const SCHOOL_PUBLISHER_JABATAN = [
        'kepala tata usaha',
        'kepala staf tata usaha',
        'tata usaha',
        'staf tata usaha',
    ];

    public static function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::isGlobal($user) || self::isSchoolPublisher($user);
    }

    public static function isGlobal(?User $user): bool
    {
        return (bool) ($user?->isSystemAdmin()
            || $user?->isSuperAdmin()
            || $user?->hasRole('Humas Personalia'));
    }

    public static function isSchoolPublisher(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(self::SCHOOL_PUBLISHER_ROLES)) {
            return true;
        }

        if (! $user->hasRole('Satuan Pendidikan')) {
            return false;
        }

        return UserJabatan::isSchoolLeader($user)
            || UserJabatan::hasAnyLoose($user, self::SCHOOL_PUBLISHER_JABATAN)
            || School::query()->where('principal_user_id', $user->id)->exists();
    }
}
