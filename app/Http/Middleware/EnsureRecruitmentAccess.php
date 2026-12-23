<?php

namespace App\Http\Middleware;

use App\Models\RecruitmentApplicationStage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modul rekrutmen (GTK recruitment + ATS) berisi data pribadi pelamar dan
 * keputusan seleksi. Hanya admin dan pemilik modul (Humas Personalia /
 * Personalia) yang boleh membuka; penilai yang ditunjuk hanya boleh melihat
 * dan memberi penilaian pada wawancara miliknya sendiri.
 */
class EnsureRecruitmentAccess
{
    public const OWNER_ROLES = ['Humas Personalia', 'Personalia'];

    private const INTERVIEWER_ROUTES = [
        'user.ats.interviews.show',
        'user.ats.interviews.add-feedback',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 401);

        if ($user->isSystemAdmin() || $user->isSuperAdmin() || $user->hasAnyRole(self::OWNER_ROLES)) {
            return $next($request);
        }

        if ($this->isAssignedInterviewer($request, (string) $user->id)) {
            return $next($request);
        }

        abort(403, 'Modul rekrutmen hanya untuk Personalia.');
    }

    private function isAssignedInterviewer(Request $request, string $userId): bool
    {
        if (! in_array($request->route()?->getName(), self::INTERVIEWER_ROUTES, true)) {
            return false;
        }

        $interview = $request->route('interview');
        if (! $interview instanceof RecruitmentApplicationStage) {
            $interview = RecruitmentApplicationStage::find($interview);
        }

        return $interview && (string) $interview->penilai_id === $userId;
    }
}
