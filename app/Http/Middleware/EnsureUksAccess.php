<?php

namespace App\Http\Middleware;

use App\Support\UserJabatan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modul UKS menyimpan data kesehatan santri (rekam medis, resep, rujukan).
 * Hanya admin, staf UKS (role atau jabatan/tugas tambahan UKS) yang boleh
 * membuka; Pimpinan boleh membaca. Rute konseling lama di bawah /uks adalah
 * alias menu Kesiswaan, jadi mengikuti aturan Kesiswaan, bukan UKS.
 */
class EnsureUksAccess
{
    public const UKS_ROLES = ['UKS', 'Kepala UKS', 'Admin UKS', 'Admin UKS Putra', 'Admin UKS Putri', 'Admin Kesehatan'];

    private const KESISWAAN_ALIAS_PREFIX = 'user.uks.counseling-records.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        if (str_starts_with((string) $request->route()?->getName(), self::KESISWAAN_ALIAS_PREFIX)) {
            return $next($request);
        }

        if ($user->isSystemAdmin() || $user->isSuperAdmin() || self::isUksStaff($user)) {
            return $next($request);
        }

        if ($user->hasRole('Pimpinan') && $request->isMethodSafe()) {
            return $next($request);
        }

        abort(403, 'Modul UKS hanya untuk petugas kesehatan.');
    }

    public static function isUksStaff($user): bool
    {
        if ($user->hasAnyRole(self::UKS_ROLES)) {
            return true;
        }

        foreach (UserJabatan::candidates($user) as $jabatan) {
            if (preg_match('/\buks\b/', $jabatan) || str_contains($jabatan, 'kesehatan')) {
                return true;
            }
        }

        return false;
    }
}
