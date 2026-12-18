@php
    /* ── Super Admin bypass ──────────────────────────────────────────── */
    $showAll = $isSystemAdmin ?? false;

    /* ── Helper URL ──────────────────────────────────────────────────── */
    $tahfidzUrl = function (string $routeName, array $extra = []) {
        try {
            return route($routeName, array_merge(['userId' => auth()->id()], $extra));
        } catch (\Throwable $e) {
            return '#';
        }
    };

    /* ── Jabatan ─────────────────────────────────────────────────────── */
    $isKepalaTahfidz = $hasJabatan('Kepala Departemen Tahfidz');
    $isWakilTahfidz  = $hasJabatan('Wakil Kepala Departemen Tahfidz');
    $isTUTahfidz     = $hasJabatan('Tata Usaha Departemen Tahfidz');

    $isStruktural    = $isKepalaTahfidz || $isWakilTahfidz;
    $isAdmin         = $isTUTahfidz;
@endphp

<li class="menu-title"><span>Utama</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ $currentRoute === 'root' ? ' active' : '' }}"
       href="{{ route('root') }}">
        <i class="ri-home-6-line"></i><span>Beranda</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.profile.']) ? ' active' : '' }}"
       href="{{ route('user.profile.my', ['userId' => $userId]) }}">
        <i class="ri-user-line"></i><span>Profil Saya</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.notifications.']) ? ' active' : '' }}"
       href="{{ route('user.notifications.page', ['userId' => $userId]) }}">
        <i class="ri-notification-3-line"></i><span>Notifikasi</span>
    </a>
</li>

{{-- Disembunyikan dulu: fungsi menu belum maksimal, tampilkan kembali dengan
     menghapus baris @if(false) dan @endif pasangannya. --}}
@if(false)
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.todos.']) ? ' active' : '' }}"
       href="{{ route('user.todos.index', ['userId' => $userId]) }}">
        <i class="ri-checkbox-multiple-line"></i><span>To-Do List</span>
    </a>
</li>
@endif

@if($showAll || $isStruktural || $isAdmin)
{{-- Disembunyikan dulu: fungsi menu belum maksimal, tampilkan kembali dengan
     menghapus baris @if(false) dan @endif pasangannya. --}}
@if(false)
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.approvals.']) ? ' active' : '' }}"
       href="{{ route('user.approvals.index', ['userId' => $userId]) }}">
        <i class="ri-check-double-line"></i><span>Approval Center</span>
    </a>
</li>
@endif
@endif

@if(($showAll || $isKepalaTahfidz) && menu_allowed('tahfidz'))
    <li class="menu-title"><span>Master Kurikulum</span></li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.muqorror.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.muqorror.index') }}">
            <i class="ri-book-open-line"></i><span>Muqorror Tahfizh</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.rpp.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.rpp.index') }}">
            <i class="ri-file-list-3-line"></i><span>RPP Tahfizh & Iqro’</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.standards.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.standards.index') }}">
            <i class="ri-ruler-2-line"></i><span>Standar Penilaian</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.mapping.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.mapping.index') }}">
            <i class="ri-map-2-line"></i><span>Mapping Surah &amp; Juz</span>
        </a>
    </li>

    <li class="menu-title"><span>Halaqah &amp; Penilaian</span></li>
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.halaqah.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.halaqah.index') }}">
            <i class="ri-team-line"></i><span>Halaqah</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.setoran.', 'user.tahfidz.input.', 'user.tahfidz.setoran-bulk.', 'user.tahfidz.monitoring.sheet']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.setoran.index') }}">
            <i class="ri-file-add-line"></i><span>Setoran & Verifikasi</span>
        </a>
    </li>
@endif
@if(menu_allowed('tahfidz') && ! in_array('Satuan Pendidikan', $userRoles ?? [], true)
    && ! \App\Support\TeacherWorkspace::hasTeachingRole($userId))
    @if(! $showAll && ! $isKepalaTahfidz)
        <li class="menu-title"><span>Penilaian</span></li>
    @endif
    @include('layouts.sidebar.partials.buku-nilai-tahfidz', ['personalBooks' => collect()])
@endif

@if(($showAll || $isStruktural || $isAdmin) && menu_allowed('tahfidz'))
    <li class="menu-title"><span>Progres &amp; Monitoring</span></li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.student-achievements.', 'user.student-achievement.']) && request('type') === 'quran' ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.student-achievement.index', ['type' => 'quran']) }}">
            <i class="ri-book-2-line"></i><span>Rekap Hafalan Qur'an</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.student-achievements.', 'user.student-achievement.']) && request('type') === 'hadits' ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.student-achievement.index', ['type' => 'hadits']) }}">
            <i class="ri-book-mark-line"></i><span>Rekap Hafalan Hadits</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.monitoring.index', 'user.tahfidz.monitoring.notify']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.monitoring.index') }}">
            <i class="ri-line-chart-line"></i><span>Monitoring & Leger Hafalan</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.audit.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.audit.index') }}">
            <i class="ri-shield-check-line"></i><span>Audit Akhir Tahfidz</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.consistency.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.consistency.index') }}">
            <i class="ri-list-check-2"></i><span>Konsistensi Rapor–Leger</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.interventions.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.interventions.index') }}">
            <i class="ri-task-line"></i><span>Tindak Lanjut</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.progress.', 'user.tahfidz.targets.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.progress.index') }}">
            <i class="ri-line-chart-line"></i><span>Progres &amp; Target Hafalan</span>
        </a>
    </li>
@endif

@if(($showAll || $isStruktural) && menu_allowed('tahfidz'))
    <li class="menu-title"><span>Ujian & Sertifikasi</span></li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.tasmi.']) && ! str_starts_with($currentRoute, 'user.tahfidz.tasmi.certificate') ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.tasmi.index') }}">
            <i class="ri-award-line"></i><span>Sesi Tasmi’ & Penilaian</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.tasmi.certificates', 'user.tahfidz.tasmi.certificate.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.tasmi.certificates') }}">
            <i class="ri-certificate-line"></i><span>Penerbitan Syahadah</span>
        </a>
    </li>
@endif

@if(($showAll || $isStruktural || $isAdmin) && menu_allowed('tahfidz-pelengkap'))
    <li class="menu-title"><span>Data Pendukung</span></li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.students.index', 'user.students.show']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.students.index') }}">
            <i class="ri-user-star-line"></i><span>Data Santri</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.gtk.indexguru']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.gtk.indexguru') }}">
            <i class="ri-user-3-line"></i><span>Data Guru Tahfidz</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.dokumen-iso.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.dokumen-iso.index') }}">
            <i class="ri-folder-shield-2-line"></i><span>Dokumen Mutu (ISO)</span>
        </a>
    </li>

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.kaldik.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.kaldik.index') }}">
            <i class="ri-calendar-event-line"></i><span>Kalender Kegiatan</span>
        </a>
    </li>
@endif

@if(($showAll || $isStruktural || $isAdmin) && (menu_allowed('tahfidz') || menu_allowed('tahfidz-pelengkap')))
    <li class="menu-title"><span>Laporan</span></li>
@endif
@if(($showAll || $isKepalaTahfidz) && menu_allowed('tahfidz'))
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.reports.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.reports.index') }}">
            <i class="ri-bar-chart-box-line"></i><span>Laporan &amp; Grafik</span>
        </a>
    </li>
@endif
@if(($showAll || $isStruktural || $isAdmin) && menu_allowed('tahfidz'))
    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.executive.']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.tahfidz.executive.index') }}">
            <i class="ri-bar-chart-box-line"></i><span>Laporan Eksekutif</span>
        </a>
    </li>
@endif
@if(($showAll || $isStruktural || $isAdmin) && menu_allowed('tahfidz-pelengkap'))

    <li class="nav-item">
        <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.laporan.index', 'user.laporan.santri', 'user.laporan.gtk']) ? ' active' : '' }}"
           href="{{ $tahfidzUrl('user.laporan.index') }}">
            <i class="ri-file-list-2-line"></i><span>Laporan Santri &amp; Guru</span>
        </a>
    </li>
@endif
