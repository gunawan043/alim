<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang terpusat untuk semua route `asrama/{asramaUuid}/…`.
 *
 * Sebelumnya hanya sebagian controller asrama yang memanggil
 * `User::canAccessDormitory()`, sehingga pegawai mana pun bisa membuka,
 * menerbitkan, atau mem-broadcast data asrama lain cukup dengan mengganti
 * UUID di URL. Middleware ini menolak (403) bila pengguna tidak ditugaskan
 * ke asrama tersebut, kecuali role Pimpinan (Mudir/Wadir).
 *
 * Sengaja TIDAK memakai izin `dormitory-master-all-access`: izin itu
 * diturunkan dari `roles.level <= 4`, padahal level di RoleSeeder adalah
 * urutan unit (Satuan Pendidikan = 3, Asrama = 4), bukan hierarki.
 */
class EnsureDormitoryAccess
{
    private const LEADERSHIP_ROLE = 'Pimpinan';

    public function handle(Request $request, Closure $next): Response
    {
        $dormitoryId = $request->route('asramaUuid');

        if (! is_string($dormitoryId) || $dormitoryId === '') {
            return $next($request);
        }

        $user = $request->user();
        abort_if($user === null, 401);

        $allowed = (method_exists($user, 'canAccessDormitory') && $user->canAccessDormitory($dormitoryId))
            || (method_exists($user, 'hasRole') && $user->hasRole(self::LEADERSHIP_ROLE));

        abort_unless($allowed, 403, 'Anda tidak ditugaskan pada asrama ini.');

        return $next($request);
    }
}
