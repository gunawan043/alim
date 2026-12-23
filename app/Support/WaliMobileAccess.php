<?php

namespace App\Support;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Siapa yang boleh memakai aplikasi mobile wali santri.
 *
 * - Akun wali (`is_wali`) atau akun dengan tautan santri aktif.
 * - Akun GTK aktif (punya peran staf) yang juga orang tua/wali: boleh masuk
 *   untuk menghubungkan anaknya. Token mobile mereka hanya berhak wali
 *   (lihat `waliAbilities()`), dan flag `is_wali` TIDAK diubah karena web
 *   ALIM memakainya untuk membedakan portal wali dari portal pegawai.
 */
final class WaliMobileAccess
{
    public static function isWali(User $user): bool
    {
        return (bool) $user->is_wali || $user->activeWaliSantri()->exists();
    }

    /** Akun GTK = punya minimal satu peran staf. */
    public static function isStaff(User $user): bool
    {
        try {
            return $user->effectiveRoles() !== [];
        } catch (\Throwable) {
            return false;
        }
    }

    /** Boleh login ke aplikasi mobile wali (akun aktif dicek terpisah). */
    public static function canSignIn(User $user): bool
    {
        return self::isWali($user) || self::isStaff($user);
    }

    /** Permintaan memakai token yang diterbitkan login mobile (`mobile:...`). */
    public static function usesMobileToken(User $user): bool
    {
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken
            && str_starts_with((string) $token->name, TokenName::SURFACE_MOBILE.':');
    }

    /**
     * Hak token mobile: selalu hanya hak wali, apa pun peran staf akunnya.
     * Peran staf (admin = `*`, guru/musyrif = tulis nilai/presensi) tidak
     * boleh terbawa ke aplikasi wali.
     *
     * @return list<string>
     */
    public static function waliAbilities(): array
    {
        return AbilityRegistry::forRoles(['wali']);
    }
}
