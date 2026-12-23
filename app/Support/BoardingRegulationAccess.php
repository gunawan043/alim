<?php

namespace App\Support;

use App\Models\Dormitory;
use App\Models\User;

/**
 * Siapa yang boleh MENGUBAH peraturan asrama (berlaku untuk seluruh pondok).
 * Membaca tetap terbuka bagi pegawai yang menunya tampil (Staf Perizinan,
 * Humas, Keamanan, dsb.).
 */
final class BoardingRegulationAccess
{
    /** @var list<string> */
    public const MANAGER_ROLES = ['Pimpinan', 'Asrama', 'Kepala Asrama', 'Admin Asrama', 'Satuan Keamanan'];

    public static function canManage(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        if ($user->hasAnyRole(self::MANAGER_ROLES)) {
            return true;
        }

        return Dormitory::query()->where('head_id', $user->id)->exists();
    }
}
