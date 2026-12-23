<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Data induk lintas sekolah (tahun ajaran, satuan kerja, jabatan, jenis GTK,
 * tugas tambahan) boleh DIBACA pegawai, tetapi hanya boleh DIUBAH oleh
 * System/Super Admin atau role pemilik modul yang disebut sebagai parameter,
 * mis. `master.write:Humas Personalia,Personalia`.
 *
 * Request GET/HEAD selalu diteruskan; aksi tulis lain (POST/PUT/PATCH/DELETE)
 * ditolak 403 bila pengguna tidak berhak.
 */
class EnsureMasterDataWriter
{
    public function handle(Request $request, Closure $next, string ...$ownerRoles): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $user = $request->user();
        abort_if($user === null, 401);

        $isAdmin = (method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin())
            || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin());

        $ownsModule = $ownerRoles !== []
            && method_exists($user, 'hasAnyRole')
            && $user->hasAnyRole($ownerRoles);

        abort_unless($isAdmin || $ownsModule, 403, 'Anda tidak berwenang mengubah data induk ini.');

        return $next($request);
    }
}
