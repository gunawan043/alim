<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modul milik Humas Personalia (mis. jenjang karir: mutasi, promosi,
 * talent pool, suksesi). Hanya admin dan role pemilik yang boleh membuka.
 * Parameter "head" membatasi aksi persetujuan ke Kepala Personalia atau
 * Pimpinan.
 */
class EnsurePersonaliaOwner
{
    public const OWNER_ROLES = ['Humas Personalia', 'Personalia'];

    private const HEAD_TITLES = ['kepala humas & personalia', 'kepala humas', 'kepala personalia', 'wakil kepala personalia'];

    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return $next($request);
        }

        if ($level === 'head') {
            abort_unless(
                $user->hasRole('Pimpinan') || ($user->hasAnyRole(self::OWNER_ROLES) && self::isHead($user)),
                403,
                'Persetujuan hanya oleh Kepala Personalia atau Pimpinan.'
            );

            return $next($request);
        }

        abort_unless($user->hasAnyRole(self::OWNER_ROLES), 403, 'Modul ini hanya untuk Humas Personalia.');

        return $next($request);
    }

    public static function isHead($user): bool
    {
        $jabatan = strtolower(trim((string) ($user->employment()->value('jabatan') ?? '')));

        foreach (self::HEAD_TITLES as $title) {
            if ($jabatan !== '' && str_contains($jabatan, $title)) {
                return true;
            }
        }

        return false;
    }
}
