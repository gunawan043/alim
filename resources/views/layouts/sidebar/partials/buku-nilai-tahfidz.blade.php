@php
    $bukuTahfidz = \App\Support\TeacherWorkspace::singleTahfidzBook($userId, $personalBooks);
    $bukuUrl = $bukuTahfidz
        ? route('user.schools.guru-mapel.w1', ['userId' => $userId, 'adminBookId' => $bukuTahfidz->id])
        : route('user.schools.guru-mapel.index', ['userId' => $userId]);
    $bukuAktif = isActiveAny($currentRoute, ['user.schools.guru-mapel.', 'user.tahfidz.gradebook.', 'user.tahfidz.penilaian.'])
        || ((! ($showTahfidzTeacher ?? false) || ($teacherOnMapelTahfidz ?? false)) && request()->routeIs('user.tahfidz.attendance.*'));
@endphp
<li class="nav-item">
    <a class="nav-link menu-link{{ $bukuAktif ? ' active' : '' }}" href="{{ $bukuUrl }}">
        <i class="ri-book-3-line"></i><span>Buku Nilai</span>
        @include('layouts.sidebar.partials.indicator-badge', ['key' => 'nilai_guru', 'title' => 'Buku nilai yang belum lengkap'])
    </a>
</li>
