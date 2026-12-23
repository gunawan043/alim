<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\User;
use App\Services\SchoolGroupService;
use App\Services\ViewAsService;
use App\Support\TeacherWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SchoolContextMiddleware
 *
 * Runs after auth and role.access middleware.
 * Determines the "school context" for the current user request:
 *
 * - `$request->schoolContext`    : School|null  — the school this user is scoped to
 * - `$request->isGlobalView`     : bool         — can see all schools
 * - `$request->schoolContextId`  : string|null  — UUID of scoped school
 *
 * Logic:
 * 1. If user has `view_global_school_data` permission → global view (no filter)
 * 2. Otherwise, determine school from gtk_employments
 * 3. If no school assigned → user must be redirected to school selection
 *
 * Usage in controllers:
 *   $schoolId = request()->schoolContextId;
 *   if (request()->isGlobalView) { ... } // show all
 */
class SchoolContextMiddleware
{
    public function __construct(
        private SchoolGroupService $schoolGroupService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // Can this user see all schools?
        $isGlobalView = SchoolGroupService::userCanGlobalView($user);
        $request->attributes->set('isGlobalView', $isGlobalView);

        $isSystemAdmin = method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin();
        $isSuperAdmin = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();

        $viewAs = app(ViewAsService::class);
        $canUseViewAs = ($isSystemAdmin || $isSuperAdmin) && $viewAs->isViewingAs();
        $effectiveUserId = $viewAs->getCurrentViewUserId();
        $isRoleOnly = $viewAs->isRoleOnly();

        // View-As context: when SA or Super Admin is Viewing-As a role/user, force a
        // scoped school context from the ViewAsService so the impersonated user
        // is NOT granted global access (they wouldn't have it in reality).
        if ($canUseViewAs) {
            // If Login-As (specific user), resolve their school
            if ($effectiveUserId !== null) {
                $targetUser = User::find($effectiveUserId);
                if ($targetUser) {
                    $viewAs->setCurrentViewRole($targetUser->getRoleNames()->first());
                    $school = SchoolGroupService::getUserSchool($targetUser);
                    $request->attributes->set('schoolContextId', $school?->id);
                    $request->attributes->set('schoolContext', $school);
                    $request->attributes->set('schoolGender', $school?->school_gender);
                    $request->attributes->set('saSchoolScoped', true);
                    $request->attributes->set('isGlobalView', false);
                    $request->attributes->set('viewAsForced', true);

                    return $next($request);
                }
            }

            $viewAsRole = $viewAs->getCurrentViewRole();
            if ($viewAsRole !== null) {
                $ctx = $viewAs->getCurrentViewContext();
                $ctxSchoolId = $ctx['school_id'] ?? null;
                $ctxDormitoryId = $ctx['dormitory_id'] ?? null;
                if ($ctxDormitoryId) {
                    $request->attributes->set('viewAsDormitoryId', $ctxDormitoryId);
                }
                if ($ctxSchoolId) {
                    $school = School::find($ctxSchoolId);
                    $request->attributes->set('schoolContextId', $school?->id);
                    $request->attributes->set('schoolContext', $school);
                    $request->attributes->set('schoolGender', $school?->school_gender);
                    $request->attributes->set('saSchoolScoped', true);
                    $request->attributes->set('isGlobalView', false);
                    $request->attributes->set('viewAsForced', true);

                    return $next($request);
                }

                // Role-only mode (View As without Login As): use the real user's own
                // school — don't block global-view admins from switching roles.
                if ($isRoleOnly && $isSystemAdmin) {
                    return $next($request);
                }

                // View-as active but no explicit school picked — force scoped
                // based on the real user's own school employment (so SA/Super
                // Admin can preview data scoped to their own school).
                $school = SchoolGroupService::getUserSchool($user);
                $request->attributes->set('schoolContext', $school);
                $request->attributes->set('schoolContextId', $school?->id);
                $request->attributes->set('schoolGender', $school?->school_gender);
                $request->attributes->set('saSchoolScoped', true);
                $request->attributes->set('isGlobalView', false);
                $request->attributes->set('viewAsForced', true);

                return $next($request);
            }
        }

        if ($isGlobalView) {
            // Super Admin: check session for scoped view
            // Session stores 'sa_school_id' when SA picks a specific school
            $saSchoolId = $request->session()->get('sa_school_id');

            if ($saSchoolId) {
                $school = School::find($saSchoolId);
                $request->attributes->set('schoolContextId', $school?->id);
                $request->attributes->set('schoolContext', $school);
                $request->attributes->set('schoolGender', $school?->school_gender);
                $request->attributes->set('saSchoolScoped', true);
            } else {
                // True global view — no restriction
                $request->attributes->set('schoolContextId', null);
                $request->attributes->set('schoolContext', null);
                $request->attributes->set('schoolGender', null);
                $request->attributes->set('saSchoolScoped', false);
            }

            return $next($request);
        }

        // Scoped user: determine their school from employment/work unit
        $school = SchoolGroupService::getUserSchool($user);

        // GTK yang ditempatkan di luar satuan pendidikan (mis. Kepala Asrama)
        // tetapi punya SK mengajar: sekolahnya ditentukan dari SK mengajar,
        // supaya Menu Guru dan data yang terkait tidak kosong.
        if (! $school) {
            $teacherSchoolId = TeacherWorkspace::preferredSchoolId($user->id);
            if ($teacherSchoolId) {
                $school = School::find($teacherSchoolId);
            }
        }

        // GTK asrama tanpa SK mengajar: sekolah diambil dari satuan pendidikan
        // asal asrama tempat ia bertugas. Tanpa ini schoolContextId kosong dan
        // halaman data santri menampilkan santri dari semua sekolah.
        if (! $school) {
            $dormitorySchoolId = \App\Support\DormitorySchool::schoolIdFor($user->id);
            if ($dormitorySchoolId) {
                $school = School::find($dormitorySchoolId);
            }
        }

        // Fail-closed untuk pegawai tingkat sekolah: tanpa sekolah terdeteksi,
        // schoolContextId kosong berarti "tanpa filter" di banyak controller,
        // sehingga ia melihat data semua sekolah. Unit tingkat pondok (URT,
        // Keuangan, UKS, Humas, ...) memang lintas sekolah dan tidak terkena.
        if (! $school && $this->isSchoolLevelOnly($user) && ! $this->isSchoollessAllowedRoute($request)) {
            abort(403, 'Data kepegawaian Anda belum terhubung ke satuan pendidikan. Hubungi Tata Usaha atau administrator.');
        }

        $request->attributes->set('schoolContext', $school);
        $request->attributes->set('schoolContextId', $school?->id);
        $request->attributes->set('schoolGender', $school?->school_gender);
        $request->attributes->set('saSchoolScoped', false);

        return $next($request);
    }

    /**
     * Pegawai yang seluruh perannya bertingkat sekolah dan tidak punya
     * penempatan satuan kerja apa pun (data kepegawaiannya belum lengkap).
     */
    private function isSchoolLevelOnly(User $user): bool
    {
        $roles = $user->getRoleNames()->all();

        if ($roles === [] || array_diff($roles, self::SCHOOL_LEVEL_ROLES) !== []) {
            return false;
        }

        // Ditempatkan di satuan kerja non-sekolah (unit pondok) = bukan
        // pegawai sekolah yang datanya hilang; jangan dikunci.
        return ! \App\Models\GtkWorkUnit::where('user_id', $user->id)->exists();
    }

    private function isSchoollessAllowedRoute(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        foreach (self::SCHOOLLESS_ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private const SCHOOL_LEVEL_ROLES = ['Satuan Pendidikan'];

    /** Rute yang tetap terbuka agar pegawai bisa melengkapi profil & membaca notifikasi. */
    private const SCHOOLLESS_ROUTE_PREFIXES = ['user.profile.my', 'user.notifications.'];
}
