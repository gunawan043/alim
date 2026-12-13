<!-- Asrama Sidebar — Kepala Asrama, Admin Asrama, Asrama, Wali Asrama -->

@php
$currentRoute = request()->route() ? request()->route()->getName() : '';
$currentUser = auth()->user();
$userId = $currentUser->id;

$routeInstance = request()->route();
$routeParams = $routeInstance ? $routeInstance->parameters() : [];
$asramaUuid = $routeParams['asramaUuid'] ?? null;
$hasAsramaContext = !empty($asramaUuid);

// Flag akses global (Super/System Admin). Aman bila variabel belum di-set dari parent view.
$showAll = $showAll ?? (
    (method_exists($currentUser, 'isSuperAdmin') && $currentUser->isSuperAdmin())
    || (method_exists($currentUser, 'isSystemAdmin') && $currentUser->isSystemAdmin())
);

/*
|--------------------------------------------------------------------------
| View-As Context
|--------------------------------------------------------------------------
*/
if (!$hasAsramaContext) {
    $viewAsDormitoryId = request()->attributes->get('viewAsDormitoryId');

    if ($viewAsDormitoryId) {
        $asramaUuid = $viewAsDormitoryId;
        $hasAsramaContext = true;
    }
}

/*
|--------------------------------------------------------------------------
| Fallback: asrama yang terkait dengan user, lalu first active dormitory
|--------------------------------------------------------------------------
| Jangan langsung memilih asrama aktif pertama. Kepala/Wakil Asrama harus
| diarahkan ke asrama yang menjadi tanggung jawabnya.
*/
if (!$hasAsramaContext) {
    $preferredAsrama = \App\Models\Dormitory::query()
        ->where('is_active', true)
        ->where(function ($query) use ($userId) {
            $query->where('head_id', $userId)
                ->orWhereIn('work_unit_id', function ($sub) use ($userId) {
                    $sub->select('work_unit_id')
                        ->from('gtk_work_unit')
                        ->where('user_id', $userId);
                });
        })
        ->orderBy('name')
        ->first();

    if (!$preferredAsrama) {
        $schoolId = $currentUser->employment?->school_id;
        if ($schoolId) {
            $preferredAsrama = \App\Models\Dormitory::query()
                ->where('is_active', true)
                ->where('school_id', $schoolId)
                ->orderBy('name')
                ->first();
        }
    }

    // Jangan pernah memilih asrama yang tidak dapat diakses user (penyebab 403).
    if ($preferredAsrama && ! $currentUser->canAccessDormitory($preferredAsrama->id)) {
        $preferredAsrama = null;
    }

    if (!$preferredAsrama) {
        $preferredAsrama = \App\Models\Dormitory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->first(fn ($dormitory) => $currentUser->canAccessDormitory($dormitory->id));
    }

    $firstAsrama = $preferredAsrama ?? \App\Models\Dormitory::query()
        ->where('is_active', true)
        ->orderBy('name')
        ->get()
        ->first(fn ($dormitory) => $currentUser->canAccessDormitory($dormitory->id));

    if ($firstAsrama) {
        $asramaUuid = $firstAsrama->id;
        $hasAsramaContext = true;
    }
}

$asramaProfileFallback = route(
    'user.asrama.my-profile',
    ['userId' => $userId]
);

// Dipakai menu scan/kedatangan lintas asrama. Pakai asrama aktif, lalu
// fallback ke asrama aktif pertama agar link tidak pernah hilang.
$scanAsramaId = $scanAsramaId ?? $asramaUuid;

/*
|--------------------------------------------------------------------------
| Helper Active Route
|--------------------------------------------------------------------------
*/
if (! function_exists('isActiveAsr')) {
    function isActiveAsr($routeName, $pattern)
    {
        if (!$routeName) {
            return false;
        }

        return str_starts_with($routeName, $pattern);
    }
}

/*
|--------------------------------------------------------------------------
| GTK Access
|--------------------------------------------------------------------------
*/
$currentUserJob = $currentUser->gtkEmployment?->jabatan;

$isKepalaAsrama = in_array($currentUserJob, [
    'Kepala Sekolah',
    'Kepala Asrama',
    'Kepala Departemen Tahfidz',
    'Kepala Departemen Bahasa',
    'Kepala Departemen Kesiswaan',
]) || \App\Models\Dormitory::where('head_id', $userId)->where('is_active', true)->exists();

$canApproveRewards = $hasAsramaContext && $asramaUuid
    ? app(\App\Services\Boarding\DormitoryPolicyAccess::class)
        ->canApproveReward($currentUser, $asramaUuid)
    : false;
$pendingRewardApprovals = ($canApproveRewards && $asramaUuid)
    ? \App\Models\DormitoryRewardRequest::query()
        ->where('dormitory_id', $asramaUuid)
        ->where('status', \App\Models\DormitoryRewardRequest::STATUS_PENDING)
        ->count()
    : 0;
@endphp

@php
    // Dipakai untuk dedupe menu Kedatangan Santri antara scope global dan per-asrama.
    $isStafPerizinanGlobal = $hasJabatan('Staf Perizinan') || $hasTugas('Staf Perizinan');
    $userGender = $user->gender ?? $user->assigned_gender ?? null;
    $genderLabel = match($userGender) {
        'L', 'putra', 'male'   => 'Putra',
        'P', 'putri', 'female' => 'Putri',
        default                => 'Semua',
    };
@endphp

@if(! school_supports_boarding())
    <div class="alert alert-warning m-3 small">
        <i class="ri-information-line me-1"></i>
        Modul asrama tidak tersedia untuk satuan pendidikan <strong>non-boarding</strong>.
    </div>
@else



{{-- ================================================================
     MENU UTAMA
================================================================= --}}
<li class="menu-title">
    <span>Menu Utama</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ in_array($currentRoute, ['root', 'user.dashboard.asrama'], true) ? ' active' : '' }}"
       href="{{ route('root') }}">
        <i class="ri-home-6-line"></i>
        <span>Dashboard</span>
    </a>
</li>

@if($isDualUnitHead ?? false)
<li class="nav-item">
    <a class="nav-link menu-link{{ $currentRoute === 'user.dashboard.choose' ? ' active' : '' }}"
       href="{{ route('user.dashboard.choose', ['userId' => $userId]) }}">
        <i class="ri-arrow-left-right-line"></i>
        <span>Pilih Dashboard</span>
    </a>
</li>
@endif

<li class="nav-item">
    <a class="nav-link menu-link{{ $currentRoute === 'user.profile.my' ? ' active' : '' }}"
       href="{{ route('user.profile.my', ['userId' => $userId]) }}">
        <i class="ri-user-line"></i>
        <span>Profile</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        $currentRoute === 'user.asrama.my-profile' ||
        $currentRoute === 'user.asrama.show'
        ? ' active' : ''
    }}"
       href="{{ route('user.asrama.my-profile', ['userId' => $userId]) }}">
        <i class="ri-hotel-line"></i>
        <span>Profil Asrama</span>
    </a>
</li>

{{-- ================================================================
     OPERASIONAL
================================================================= --}}
<li class="menu-title">
    <span>Operasional</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.residents.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.residents.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-user-follow-line"></i>
        <span>Penghuni</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.attendance.') && ! isActiveAsr($currentRoute, 'user.asrama.attendance.recap')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.attendance.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-calendar-check-line"></i>
        <span>Absensi</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.attendance.recap') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.attendance.recap', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-file-chart-line"></i>
        <span>Rekap Absensi</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.daily-tasks.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.daily-tasks.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-checkbox-multiple-line"></i>
        <span>Tugas Harian</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.task-assignments.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.task-assignments.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-user-settings-line"></i>
        <span>Pembagian Tugas</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.permits.') && ! isActiveAsr($currentRoute, 'user.asrama.permits.scan')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.permits.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-pass-valid-line"></i>
        <span>Daftar Perizinan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.permits.create') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.permits.create', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-add-circle-line"></i>
        <span>Ajukan Izin</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.notifications.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.notifications.edit', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-notification-3-line"></i>
        <span>Notifikasi Kembali</span>
    </a>
</li>

@if (! (($showAll || $isStafPerizinanGlobal) && menu_allowed('asrama') && ($scanAsramaId ?? null)))
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.permits.scan') ? ' active' : '' }}"
           href="{{ $hasAsramaContext
                ? route('user.asrama.permits.scan', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
                : $asramaProfileFallback }}">
            <i class="ri-qr-scan-2-line"></i>
            <span>Scan QR Izin</span>
        </a>
    </li>
@endif

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.dormitory-returns.statistics') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.dormitory-returns.statistics', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-bar-chart-box-line"></i>
        <span>Statistik Kepulangan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.visits.') && ! isActiveAsr($currentRoute, 'user.asrama.visits.scan')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.visits.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-footprint-line"></i>
        <span>Kunjungan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.visits.scan') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.visits.scan', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-qr-scan-line"></i>
        <span>Scan QR Kunjungan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.visitor-restrictions.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.visitor-restrictions.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-forbid-2-line"></i>
        <span>Blacklist Tamu</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.room-moves.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.room-moves.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-arrow-left-right-line"></i>
        <span>Mutasi Kamar</span>
    </a>
</li>


{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION — PERIZINAN LINTAS ASRAMA (Staf Perizinan)
     Scope: semua asrama, filter gender (putra/putri)
     Akses: Staf Perizinan (jabatan atau tugas tambahan)
     ═══════════════════════════════════════════════════════════════════════════ --}}
@if(($showAll || $isStafPerizinanGlobal) && menu_allowed('asrama'))
    <li class="menu-title"><span>Perizinan Lintas Asrama</span></li>

    <li class="nav-item">
        <span class="nav-link text-muted" style="font-size:0.8rem">
            <i class="ri-information-line me-1"></i>
            Sektor: <strong>{{ $genderLabel }}</strong>
        </span>
    </li>

    {{-- Perizinan asrama (bukan halaman system-wide yang khusus admin) --}}
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.asrama.permits.index', 'user.asrama.permits.show']) ? ' active' : '' }}"
           href="{{ ($scanAsramaId ?? null)
                ? route('user.asrama.permits.index', ['userId' => $userId, 'asramaUuid' => $scanAsramaId])
                : $asramaProfileFallback }}">
            <i class="ri-pass-valid-line"></i><span>Perizinan Asrama</span>
        </a>
    </li>

    @if($scanAsramaId ?? null)
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.asrama.permits.create']) ? ' active' : '' }}"
           href="{{ route('user.asrama.permits.create', ['userId' => $userId, 'asramaUuid' => $scanAsramaId]) }}">
            <i class="ri-add-circle-line"></i><span>Ajukan Izin</span>
        </a>
    </li>
    @endif

    {{-- Scan & Verifikasi (per-asrama, pakai fallback) --}}
    @if($scanAsramaId ?? null)
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.asrama.permits.scan']) ? ' active' : '' }}"
           href="{{ route('user.asrama.permits.scan', ['userId' => $userId, 'asramaUuid' => $scanAsramaId]) }}">
            <i class="ri-qr-scan-2-line"></i><span>Scan QR Izin</span>
        </a>
    </li>
    @endif

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.asrama.permits.verify']) ? ' active' : '' }}"
           href="{{ route('user.asrama.permits.verify', ['userId' => $userId]) }}">
            <i class="ri-shield-check-line"></i><span>Verifikasi Izin</span>
        </a>
    </li>

@endif


{{-- ================================================================
     PEMBINAAN
================================================================= --}}
<li class="menu-title">
    <span>Pembinaan</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.violations.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.violations.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-error-warning-line"></i>
        <span>Pelanggaran</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.rewards.')
        && ! isActiveAsr($currentRoute, 'user.asrama.rewards.approvals.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.rewards.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-medal-line"></i>
        <span>Penghargaan</span>
    </a>
</li>

@if($canApproveRewards)
<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.rewards.approvals.')
        ? ' active' : ''
    }}"
       href="{{ route('user.asrama.rewards.approvals.index', [
            'userId' => $userId,
            'asramaUuid' => $asramaUuid,
       ]) }}">
        <i class="ri-check-double-line"></i>
        <span>Persetujuan Penghargaan</span>
        @if($pendingRewardApprovals > 0)
            <span class="badge bg-danger rounded-pill ms-auto">{{ $pendingRewardApprovals }}</span>
        @endif
    </a>
</li>
@endif

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.room-supervisors.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.room-supervisors.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-shield-user-line"></i>
        <span>Wali Kamar</span>
    </a>
</li>


{{-- ================================================================
     INFORMASI & KEGIATAN
================================================================= --}}
<li class="menu-title">
    <span>Informasi & Kegiatan</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.posts.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.posts.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-megaphone-line"></i>
        <span>Informasi</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.broadcasts.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.broadcasts.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-notification-3-line"></i>
        <span>Broadcast</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.kegiatan.') && ! isActiveAsr($currentRoute, 'user.asrama.kegiatan.schedules')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.kegiatan.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-user-follow-line"></i>
        <span>Presensi Kegiatan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.mutabaah.') ? ' active' : '' }}"
       href="{{ route('user.asrama.mutabaah.index', ['userId' => $userId]) }}">
        <i class="ri-calendar-todo-line"></i>
        <span>Waraqah Mutaba’ah</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.kegiatan.schedules') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.kegiatan.schedules', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-calendar-schedule-line"></i>
        <span>Jadwal Kegiatan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.activities.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.activities.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-file-list-3-line"></i>
        <span>Log Kegiatan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.templates.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.templates.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-git-branch-line"></i>
        <span>Template Kegiatan</span>
    </a>
</li>


{{-- ================================================================
     PUBLIKASI
================================================================= --}}
<li class="menu-title">
    <span>Publikasi</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.humas.sliders.']) ? ' active' : '' }}"
       href="{{ route('user.humas.sliders.index', ['userId' => $userId]) }}">
        <i class="ri-gallery-view-2-line"></i>
        <span>Slider Beranda</span>
    </a>
</li>


{{-- ================================================================
     SARANA & PRASARANA
================================================================= --}}
<li class="menu-title">
    <span>Sarana & Prasarana</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.wings.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.wings.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-stack-line"></i>
        <span>Gedung</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.rooms.') && ! isActiveAsr($currentRoute, 'user.asrama.rooms.placement')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.rooms.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-door-open-line"></i>
        <span>Kamar</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.rooms.placement') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.rooms.placement', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-layout-grid-line"></i>
        <span>Penempatan Kamar</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.boarding.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.boarding.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-shield-user-line"></i>
        <span>Santri Boarding</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.inventories.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.inventories.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-archive-line"></i>
        <span>Inventaris</span>
    </a>
</li>


{{-- ================================================================
     KONFIGURASI
================================================================= --}}
<li class="menu-title">
    <span>Konfigurasi</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.leave-policies')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.leave-policies.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-settings-4-line"></i>
        <span>Konfigurasi Izin</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.boarding-policies.')
        ? ' active' : ''
    }}"
       href="{{ route('user.boarding-policies.index', ['userId' => $userId]) }}">
        <i class="ri-file-shield-2-line"></i>
        <span>Kebijakan Asrama</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.point-catalog.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.point-catalog.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-list-settings-line"></i>
        <span>Katalog Poin</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.calendar.return.')
        ? ' active' : ''
    }}"
       href="{{ route('user.calendar.return.index', ['userId' => $userId]) }}">
        <i class="ri-calendar-event-line"></i>
        <span>Rencana Kepulangan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.calendar.visit.')
        ? ' active' : ''
    }}"
       href="{{ route('user.calendar.visit.index', ['userId' => $userId]) }}">
        <i class="ri-footprint-line"></i>
        <span>Rencana Kunjungan</span>
    </a>
</li>


{{-- ================================================================
     LAPORAN
================================================================= --}}
<li class="menu-title">
    <span>Laporan</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.reports.')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.reports.index', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-file-text-line"></i>
        <span>Laporan</span>
    </a>
</li>

{{-- Disembunyikan dulu: fungsi menu belum maksimal, tampilkan kembali dengan
     menghapus baris @if(false) dan @endif pasangannya. --}}
@if(false)
<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.asrama.approval-center')
        ? ' active' : ''
    }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.approval-center', [
                'userId' => $userId,
                'asramaUuid' => $asramaUuid
            ])
            : $asramaProfileFallback }}">
        <i class="ri-inbox-line"></i>
        <span>Approval Center</span>
    </a>
</li>
@endif


{{-- ================================================================
     PESERTA DIDIK
================================================================= --}}
<li class="menu-title">
    <span>Peserta Didik</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.students.') &&
        !str_contains($currentRoute, 'mahrom')
        ? ' active' : ''
    }}"
       href="{{ route('user.students.index', ['userId' => $userId]) }}">
        <i class="ri-user-star-line"></i>
        <span>Data Santri</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{
        str_contains($currentRoute, 'mahrom')
        ? ' active' : ''
    }}"
       href="{{ route('user.students.mahroms.global', ['userId' => $userId]) }}">
        <i class="ri-parent-line"></i>
        <span>Data Mahrom</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.students.mahroms.import']) ? ' active' : '' }}"
       href="{{ route('user.students.mahroms.import', ['userId' => $userId]) }}">
        <i class="ri-upload-2-line"></i>
        <span>Import Mahrom</span>
    </a>
</li>


{{-- ================================================================
     ADMINISTRASI
================================================================= --}}
@if($showAll || $isKepalaAsrama || $hasJabatan('Wakil Kepala Asrama') || $hasJabatan('Kepala Asrama'))
<li class="menu-title"><span>Administrasi</span></li>
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.operators.') ? ' active' : '' }}"
       href="{{ route('user.asrama.operators.index', ['userId' => $userId]) }}">
        <i class="ri-user-star-line"></i><span>Petugas Santri</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.asrama.imports.') ? ' active' : '' }}"
       href="{{ $hasAsramaContext
            ? route('user.asrama.imports.index', ['userId' => $userId, 'asramaUuid' => $asramaUuid])
            : $asramaProfileFallback }}">
        <i class="ri-upload-cloud-2-line"></i>
        <span>Import Data</span>
    </a>
</li>
@endif

{{-- ================================================================
     GTK — Kepala Asrama & Pejabat Terkait
================================================================= --}}
@if(($isKepalaAsrama) && menu_allowed('asrama'))

<li class="menu-title">
    <span>GTK</span>
</li>


<li class="nav-item">
    <a class="nav-link menu-link{{
        isActiveAsr($currentRoute, 'user.gtk-position-proposals.')
        ? ' active' : ''
    }}"
       href="{{ route('user.gtk-position-proposals.index', ['userId' => $userId]) }}">
        <i class="ri-arrow-up-line"></i>
        <span>Pengajuan Jabatan</span>
    </a>
</li>

@endif

{{-- ================================================================
     BAHASA (pelaksana asrama)
================================================================= --}}
<li class="menu-title">
    <span>Divisi Bahasa</span>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.bahasa.mufradat.') ? ' active' : '' }}"
       href="{{ route('user.bahasa.mufradat.index', ['userId' => $userId]) }}">
        <i class="ri-book-2-line"></i><span>Hafalan Mufradat</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.bahasa.violations.') ? ' active' : '' }}"
       href="{{ route('user.bahasa.violations.index', ['userId' => $userId]) }}">
        <i class="ri-error-warning-line"></i><span>Pelanggaran Bahasa</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.bahasa.daily.') && request('type', 'percakapan') === 'percakapan' ? ' active' : '' }}"
       href="{{ route('user.bahasa.daily.index', ['userId' => $userId, 'type' => 'percakapan']) }}">
        <i class="ri-chat-3-line"></i><span>Percakapan Harian</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.bahasa.daily.') && request('type') === 'jasus' ? ' active' : '' }}"
       href="{{ route('user.bahasa.daily.index', ['userId' => $userId, 'type' => 'jasus']) }}">
        <i class="ri-spy-line"></i><span>Monitoring Jasus</span>
    </a>
</li>


{{-- ═══════════════════════════════════════════════════════════════════════════
     REFERENSI — Kalender Pendidikan untuk semua user
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Referensi</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAsr($currentRoute, 'user.kaldik.') ? ' active' : '' }}"
       href="{{ route('user.kaldik.index', ['userId' => $userId]) }}">
        <i class="ri-calendar-event-line"></i>
        <span>Kalender Pendidikan</span>
    </a>
</li>
@endif
