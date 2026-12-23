{{-- ═══════════════════════════════════════════════════════════════════════════
     SIDEBAR: SUPER ADMIN
     ───────────────────────────────────────────────────────────────────────────
     Peran   : Data Bootstrapper + System Administrator
     Akses   : Unrestricted (bypass semua middleware role/jabatan)
     Urutan  : Mengikuti alur bootstrap sistem (fresh install)
     File    : resources/views/layouts/sidebar/super-admin/sidebar.blade.php
     ───────────────────────────────────────────────────────────────────────────
     Prasyarat (dari dispatcher):
       • $userId       — ID user yang login
       • $currentRoute — nama route yang sedang aktif
       • isActiveAny($route, [patterns]) — helper deteksi menu aktif
     ═══════════════════════════════════════════════════════════════════════════ --}}

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 1 — UMUM
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Umum</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.dashboard']) ? ' active' : '' }}"
       href="{{ route('system.dashboard') }}">
        <i class="ri-dashboard-3-line"></i><span>Dashboard Sistem</span>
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
    @include('layouts.sidebar.partials.indicator-badge', ['key' => 'notifications', 'title' => 'Notifikasi belum dibaca'])</a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.todos.']) ? ' active' : '' }}"
       href="{{ route('user.todos.index', ['userId' => $userId]) }}">
        <i class="ri-checkbox-multiple-line"></i><span>To-Do List</span>
    </a>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 2 — INISIALISASI SISTEM (BOOTSTRAP)
     ───────────────────────────────────────────────────────────────────────────
     Alur wajib saat fresh install / awal tahun ajaran:
       1. Master Lembaga        → Sekolah & Asrama didaftarkan
       2. Struktur Organisasi   → Jabatan, Divisi, Satuan Kerja
       3. Data GTK Awal         → Guru & Tendik diinput
       4. Infrastruktur         → Gedung, Ruang, Aset
       5. Konfigurasi Akademik  → Tahun Ajaran, Mapel, Kaldik
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Inisialisasi Sistem</span></li>

{{-- ─── Step 1: Master Lembaga ─────────────────────────────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.schools.', 'user.schools-global.', 'user.schools.', 'user.sa.dormitories.', 'user.dormitory-master.']) ? ' active' : '' }}"
       href="#boot_lembaga" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.sa.schools.', 'user.schools-global.', 'user.schools.', 'user.sa.dormitories.', 'user.dormitory-master.']) ? 'true' : 'false' }}"
       aria-controls="boot_lembaga">
        <i class="ri-government-line"></i><span>1. Master Lembaga</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.sa.schools.', 'user.schools-global.', 'user.schools.', 'user.sa.dormitories.', 'user.dormitory-master.']) ? ' show' : '' }}"
         id="boot_lembaga">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.sa.schools.']) ? ' active' : '' }}"
                   href="{{ route('user.sa.schools.index', ['userId' => $userId]) }}">
                    <i class="ri-building-2-line me-1"></i> Kelola Sekolah
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.schools-global.']) ? ' active' : '' }}"
                   href="{{ route('user.schools-global.index', ['userId' => $userId]) }}">
                    <i class="ri-list-check me-1"></i> Daftar Sekolah
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.sa.dormitories.']) ? ' active' : '' }}"
                   href="{{ route('user.sa.dormitories.index', ['userId' => $userId]) }}">
                    <i class="ri-hotel-line me-1"></i> Kelola Asrama Global
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.dormitory-master.']) ? ' active' : '' }}"
                   href="{{ route('user.dormitory-master.index', ['userId' => $userId]) }}">
                    <i class="ri-hotel-fill me-1"></i> Master Asrama
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ─── Step 2: Struktur Organisasi ────────────────────────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.master-data.jenis-gtk', 'user.master-data.jabatan', 'user.master-data.tugas-tambahan', 'user.master-data.satuan-kerja', 'user.work-units.', 'user.sa.divisi.', 'user.divisi.']) ? ' active' : '' }}"
       href="#boot_struktur" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.master-data.jenis-gtk', 'user.master-data.jabatan', 'user.master-data.tugas-tambahan', 'user.master-data.satuan-kerja', 'user.work-units.', 'user.sa.divisi.', 'user.divisi.']) ? 'true' : 'false' }}"
       aria-controls="boot_struktur">
        <i class="ri-node-tree"></i><span>2. Struktur Organisasi</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.master-data.jenis-gtk', 'user.master-data.jabatan', 'user.master-data.tugas-tambahan', 'user.master-data.satuan-kerja', 'user.work-units.', 'user.sa.divisi.', 'user.divisi.']) ? ' show' : '' }}"
         id="boot_struktur">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.master-data.jenis-gtk']) ? ' active' : '' }}"
                   href="{{ route('user.master-data.jenis-gtk.index', ['userId' => $userId]) }}">
                    <i class="ri-price-tag-3-line me-1"></i> Jenis GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.master-data.jabatan']) ? ' active' : '' }}"
                   href="{{ route('user.master-data.jabatan.index', ['userId' => $userId]) }}">
                    <i class="ri-briefcase-line me-1"></i> Jabatan
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.master-data.tugas-tambahan']) ? ' active' : '' }}"
                   href="{{ route('user.master-data.tugas-tambahan.index', ['userId' => $userId]) }}">
                    <i class="ri-task-line me-1"></i> Jenis Tugas Tambahan
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.master-data.satuan-kerja.', 'user.work-units.']) ? ' active' : '' }}"
                   href="{{ route('user.master-data.satuan-kerja.index', ['userId' => $userId]) }}">
                    <i class="ri-community-line me-1"></i> Satuan Kerja
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.sa.divisi.', 'user.divisi.']) ? ' active' : '' }}"
                   href="{{ route('user.sa.divisi.index', ['userId' => $userId]) }}">
                    <i class="ri-folder-2-line me-1"></i> Divisi
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ─── Step 3: Data GTK Awal ──────────────────────────────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.gtk.', 'user.gtk-requests.', 'user.gtk-positions.', 'user.gtk-position-proposals.', 'user.cross-unit-assignments.', 'user.pension.']) ? ' active' : '' }}"
       href="#boot_gtk" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.gtk.', 'user.gtk-requests.', 'user.gtk-positions.', 'user.gtk-position-proposals.', 'user.pension.']) ? 'true' : 'false' }}"
       aria-controls="boot_gtk">
        <i class="ri-team-line"></i><span>3. Data GTK Awal</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.gtk.', 'user.gtk-requests.', 'user.gtk-positions.', 'user.gtk-position-proposals.', 'user.pension.']) ? ' show' : '' }}"
         id="boot_gtk">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk.index', 'user.gtk.indexguru', 'user.gtk.indextendik']) ? ' active' : '' }}"
                   href="{{ route('user.gtk.index', ['userId' => $userId]) }}">
                    <i class="ri-list-check-2 me-1"></i> Semua GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk.create']) ? ' active' : '' }}"
                   href="{{ route('user.gtk.create', ['userId' => $userId]) }}">
                    <i class="ri-user-add-line me-1"></i> Tambah GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk.import']) ? ' active' : '' }}"
                   href="{{ route('user.gtk.import', ['userId' => $userId]) }}">
                    <i class="ri-upload-cloud-line me-1"></i> Import GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk.kepala-wakil.']) ? ' active' : '' }}"
                   href="{{ route('user.gtk.kepala-wakil.index', ['userId' => $userId]) }}">
                    <i class="ri-user-star-line me-1"></i> Kepala &amp; Wakil
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk.massal', 'user.gtk-positions.']) ? ' active' : '' }}"
                   href="{{ route('user.gtk.massal', ['userId' => $userId]) }}">
                    <i class="ri-team-settings-line me-1"></i> Manajemen GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.cross-unit-assignments.']) ? ' active' : '' }}"
                   href="{{ route('user.cross-unit-assignments.index', ['userId' => $userId]) }}">
                    <i class="ri-building-2-line me-1"></i> Penugasan dari Pondok
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.gtk-requests.']) ? ' active' : '' }}"
                   href="{{ route('user.gtk-requests.index', ['userId' => $userId]) }}">
                    <i class="ri-git-pull-request-line me-1"></i> GTK Requests
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.pension.']) ? ' active' : '' }}"
                   href="{{ route('user.pension.index', ['userId' => $userId]) }}">
                    <i class="ri-umbrella-line me-1"></i> Pensiun
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ─── Step 4: Infrastruktur ──────────────────────────────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['sarpras.gedung.', 'sarpras.ruang.', 'sarpras.aset.']) ? ' active' : '' }}"
       href="#boot_infra" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['sarpras.gedung.', 'sarpras.ruang.', 'sarpras.aset.']) ? 'true' : 'false' }}"
       aria-controls="boot_infra">
        <i class="ri-building-3-line"></i><span>4. Infrastruktur</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['sarpras.gedung.', 'sarpras.ruang.', 'sarpras.aset.']) ? ' show' : '' }}"
         id="boot_infra">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.gedung.']) ? ' active' : '' }}"
                   href="{{ route('sarpras.gedung.index', ['userId' => $userId]) }}">
                    <i class="ri-building-line me-1"></i> Gedung
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.ruang.']) ? ' active' : '' }}"
                   href="{{ route('sarpras.ruang.index', ['userId' => $userId]) }}">
                    <i class="ri-door-open-line me-1"></i> Ruang
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.aset.']) ? ' active' : '' }}"
                   href="{{ route('sarpras.aset.index', ['userId' => $userId]) }}">
                    <i class="ri-archive-line me-1"></i> Aset
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.workflow.index']) ? ' active' : '' }}"
                   href="{{ route('sarpras.workflow.index', ['userId' => $userId]) }}">
                    <i class="ri-flow-chart me-1"></i> Alur Kerja URT
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.workflow.assignment']) ? ' active' : '' }}"
                   href="{{ route('sarpras.workflow.assignment', ['userId' => $userId]) }}">
                    <i class="ri-user-settings-line me-1"></i> Penugasan &amp; Area Kerja
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['sarpras.assignment-report.index']) ? ' active' : '' }}"
                   href="{{ route('sarpras.assignment-report.index', ['userId' => $userId]) }}">
                    <i class="ri-file-list-3-line me-1"></i> Laporan Penugasan
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ─── Step 5: Konfigurasi Akademik ───────────────────────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.academic-years.', 'user.grade-levels.', 'user.subjects.', 'user.kaldik.', 'user.pekan-efektif.', 'user.kurikulum.', 'user.dokumen-iso.']) ? ' active' : '' }}"
       href="#boot_akademik" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.academic-years.', 'user.grade-levels.', 'user.subjects.', 'user.kaldik.', 'user.pekan-efektif.', 'user.kurikulum.', 'user.dokumen-iso.']) ? 'true' : 'false' }}"
       aria-controls="boot_akademik">
        <i class="ri-book-2-line"></i><span>5. Konfigurasi Akademik</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.academic-years.', 'user.grade-levels.', 'user.subjects.', 'user.kaldik.', 'user.pekan-efektif.', 'user.kurikulum.', 'user.dokumen-iso.']) ? ' show' : '' }}"
         id="boot_akademik">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.academic-years.']) ? ' active' : '' }}"
                   href="{{ route('user.academic-years.index', ['userId' => $userId]) }}">
                    <i class="ri-calendar-event-line me-1"></i> Tahun Ajaran
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.grade-levels.']) ? ' active' : '' }}"
                   href="{{ route('user.grade-levels.index', ['userId' => $userId]) }}">
                    <i class="ri-stack-line me-1"></i> Tingkat
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.subjects.']) ? ' active' : '' }}"
                   href="{{ route('user.subjects.index', ['userId' => $userId]) }}">
                    <i class="ri-book-open-line me-1"></i> Mata Pelajaran
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.kaldik.']) ? ' active' : '' }}"
                   href="{{ route('user.kaldik.index', ['userId' => $userId]) }}">
                    <i class="ri-task-line me-1"></i> Kalender Pendidikan
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.pekan-efektif.']) ? ' active' : '' }}"
                   href="{{ route('user.pekan-efektif.index', ['userId' => $userId]) }}">
                    <i class="ri-calendar-todo-line me-1"></i> Pekan Efektif
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.kurikulum.', 'user.sa.curriculum-structure.']) ? ' active' : '' }}"
                   href="{{ route('user.sa.curriculum-structure.matrix', ['userId' => $userId]) }}">
                    <i class="ri-book-open-line me-1"></i> Struktur Kurikulum
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.asesmen.', 'user.kisi-kisi-soal.', 'user.bank-soal.', 'user.paket-soal.', 'user.ljk.']) ? ' active' : '' }}"
                   href="{{ route('user.asesmen.index', ['userId' => $userId]) }}">
                    <i class="ri-file-edit-line me-1"></i> Asesmen
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.bank-soal-terpusat.']) ? ' active' : '' }}"
                   href="{{ route('user.bank-soal-terpusat.index', ['userId' => $userId]) }}">
                    <i class="ri-archive-2-line me-1"></i> Repository Soal
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.dokumen-iso.']) ? ' active' : '' }}"
                   href="{{ route('user.dokumen-iso.index', ['userId' => $userId]) }}">
                    <i class="ri-folder-shield-2-line me-1"></i> Dokumen ISO
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 3 — DATA OPERASIONAL (Super Admin: full access)
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Data Operasional</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.broadcasts.']) ? ' active' : '' }}"
       href="{{ route('user.broadcasts.index', ['userId' => $userId]) }}">
        <i class="ri-send-plane-2-line"></i><span>Broadcast</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.humas.announcements.']) ? ' active' : '' }}"
       href="{{ route('user.humas.announcements.index', ['userId' => $userId]) }}">
        <i class="ri-megaphone-line"></i><span>Pengumuman</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.humas.sliders.']) ? ' active' : '' }}"
       href="{{ route('user.humas.sliders.index', ['userId' => $userId]) }}">
        <i class="ri-gallery-view-2-line"></i><span>Slider Beranda</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.wali-links.']) ? ' active' : '' }}"
       href="{{ route('user.wali-links.index', ['userId' => $userId]) }}">
        <i class="ri-parent-line"></i><span>Penghubungan Wali</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.students.', 'user.mutations-', 'user.student-move.', 'user.alumni.']) ? ' active' : '' }}"
       href="#op_santri" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.students.', 'user.mutations-', 'user.student-move.', 'user.alumni.']) ? 'true' : 'false' }}"
       aria-controls="op_santri">
        <i class="ri-user-heart-line"></i><span>Santri</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.students.', 'user.mutations-', 'user.student-move.', 'user.alumni.']) ? ' show' : '' }}"
         id="op_santri">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.students.index']) ? ' active' : '' }}"
                   href="{{ route('user.students.index', ['userId' => $userId]) }}">
                    <i class="ri-list-check me-1"></i> Data Santri
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.students.mahroms.']) ? ' active' : '' }}"
                   href="{{ route('user.students.mahroms.global', ['userId' => $userId]) }}">
                    <i class="ri-parent-line me-1"></i> Data Mahrom
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.students.mahroms.import']) ? ' active' : '' }}"
                   href="{{ route('user.students.mahroms.import', ['userId' => $userId]) }}">
                    <i class="ri-upload-2-line me-1"></i> Import Mahrom
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.mutations-in.']) ? ' active' : '' }}"
                   href="{{ route('user.mutations-in.index', ['userId' => $userId]) }}">
                    <i class="ri-login-box-line me-1"></i> Mutasi Masuk
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.mutations-out.']) ? ' active' : '' }}"
                   href="{{ route('user.mutations-out.index', ['userId' => $userId]) }}">
                    <i class="ri-logout-box-line me-1"></i> Mutasi Keluar
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.mutations-lulus.']) ? ' active' : '' }}"
                   href="{{ route('user.mutations-lulus.index', ['userId' => $userId]) }}">
                    <i class="ri-graduation-cap-line me-1"></i> Mutasi Lulus
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.mutations-do.']) ? ' active' : '' }}"
                   href="{{ route('user.mutations-do.index', ['userId' => $userId]) }}">
                    <i class="ri-user-unfollow-line me-1"></i> Mutasi DO
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.student-move.']) ? ' active' : '' }}"
                   href="{{ route('user.student-move.index', ['userId' => $userId]) }}">
                    <i class="ri-arrow-left-right-line me-1"></i> Pindahkan Santri
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.alumni.']) ? ' active' : '' }}"
                   href="{{ route('user.alumni.index', ['userId' => $userId]) }}">
                    <i class="ri-graduation-cap-2-line me-1"></i> Alumni
                </a>
            </li>
        </ul>
    </div>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.study-groups.', 'user.teaching-assignments.', 'user.institution-decrees.']) ? ' active' : '' }}"
       href="#op_akademik" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.study-groups.', 'user.teaching-assignments.', 'user.institution-decrees.']) ? 'true' : 'false' }}"
       aria-controls="op_akademik">
        <i class="ri-school-line"></i><span>Akademik Lanjutan</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.study-groups.', 'user.teaching-assignments.', 'user.institution-decrees.']) ? ' show' : '' }}"
         id="op_akademik">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.study-groups.']) ? ' active' : '' }}"
                   href="{{ route('user.study-groups.index', ['userId' => $userId]) }}">
                    <i class="ri-group-line me-1"></i> Rombel
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.teaching-assignments.']) ? ' active' : '' }}"
                   href="{{ route('user.teaching-assignments.index', ['userId' => $userId]) }}">
                    <i class="ri-user-star-line me-1"></i> Penugasan Mengajar
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.institution-decrees.']) ? ' active' : '' }}"
                   href="{{ route('user.institution-decrees.index', ['userId' => $userId]) }}">
                    <i class="ri-file-paper-line me-1"></i> SK Lembaga
                </a>
            </li>
        </ul>
    </div>
</li>

<li class="menu-title"><span>Tugas Tambahan</span></li>
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.other-teacher-tasks.']) ? ' active' : '' }}"
       href="{{ route('user.other-teacher-tasks.index', ['userId' => $userId]) }}">
        <i class="ri-user-settings-line"></i><span>Tugas Tambahan Guru</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.absensi-gtk.', 'user.absensi.', 'user.violation-points.', 'user.student-achievements.']) ? ' active' : '' }}"
       href="#op_absensi" data-bs-toggle="collapse" role="button"
       aria-expanded="{{ isActiveAny($currentRoute, ['user.absensi-gtk.', 'user.absensi.', 'user.violation-points.', 'user.student-achievements.']) ? 'true' : 'false' }}"
       aria-controls="op_absensi">
        <i class="ri-calendar-check-line"></i><span>Absensi & Kedisiplinan</span><span class="menu-arrow"></span>
    </a>
    <div class="collapse menu-dropdown{{ isActiveAny($currentRoute, ['user.absensi-gtk.', 'user.absensi.', 'user.violation-points.', 'user.student-achievements.']) ? ' show' : '' }}"
         id="op_absensi">
        <ul class="nav nav-sm flex-column">
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.absensi-gtk.']) ? ' active' : '' }}"
                   href="{{ route('user.absensi-gtk.index', ['userId' => $userId]) }}">
                    <i class="ri-contacts-book-line me-1"></i> Absensi GTK
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.absensi.harian.']) ? ' active' : '' }}"
                   href="{{ route('user.absensi.harian.index', ['userId' => $userId]) }}">
                    <i class="ri-calendar-line me-1"></i> Absensi Santri
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.violation-points.']) ? ' active' : '' }}"
                   href="{{ route('user.violation-points.index', ['userId' => $userId]) }}">
                    <i class="ri-error-warning-line me-1"></i> Poin Pelanggaran
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link{{ isActiveAny($currentRoute, ['user.student-achievements.']) ? ' active' : '' }}"
                   href="{{ route('user.student-achievement.index', ['userId' => $userId]) }}">
                    <i class="ri-trophy-line me-1"></i> Prestasi Santri
                </a>
            </li>
        </ul>
    </div>
</li>

{{-- ─── Modul dengan link langsung (preview singkat) ───────────────────── --}}
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.asrama.']) ? ' active' : '' }}"
       href="{{ route('user.asrama.index', ['userId' => $userId]) }}">
        <i class="ri-hotel-fill"></i><span>Modul Asrama</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.uks.']) ? ' active' : '' }}"
       href="{{ route('user.uks.dashboard', ['userId' => $userId]) }}">
        <i class="ri-heart-pulse-line"></i><span>Modul UKS</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['sarpras.']) ? ' active' : '' }}"
       href="{{ route('sarpras.dashboard', ['userId' => $userId]) }}">
        <i class="ri-tools-line"></i><span>Modul Sarpras</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.boarding-policies.']) ? ' active' : '' }}"
       href="{{ route('user.boarding-policies.index', ['userId' => $userId]) }}">
        <i class="ri-file-shield-2-line"></i><span>Kebijakan Asrama</span>
    </a>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 4 — ADMINISTRASI SISTEM
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Administrasi Sistem</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.users.']) ? ' active' : '' }}"
       href="{{ route('user.sa.users.index', ['userId' => $userId]) }}">
        <i class="ri-user-settings-line"></i><span>Manajemen User</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.roles.']) ? ' active' : '' }}"
       href="{{ route('user.sa.roles.index', ['userId' => $userId]) }}">
        <i class="ri-admin-line"></i><span>Roles</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.permissions.']) ? ' active' : '' }}"
       href="{{ route('user.sa.permissions.index', ['userId' => $userId]) }}">
        <i class="ri-key-2-line"></i><span>Permissions</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.sidebar-access.']) ? ' active' : '' }}"
       href="{{ route('user.sa.sidebar-access.index', ['userId' => $userId]) }}">
        <i class="ri-layout-left-line"></i><span>Sidebar Access</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.features']) ? ' active' : '' }}"
       href="{{ route('system.features') }}">
        <i class="ri-toggle-line"></i><span>Feature Activation</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.system-settings.']) ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId]) }}">
        <i class="ri-settings-4-line"></i><span>Pengaturan Sistem</span>
    </a>

    <a class="nav-link menu-link{{ $currentRoute === 'user.sa.system-settings.index' && request('tab') === 'email' ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'email']) }}">
        <i class="ri-mail-settings-line"></i> <span>Email Sistem</span>
    </a>

    <a class="nav-link menu-link{{ $currentRoute === 'user.sa.system-settings.index' && request('tab') === 'notifications' ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'notifications']) }}">
        <i class="ri-whatsapp-line"></i> <span>WA Gateway</span>
    </a>

    <a class="nav-link menu-link{{ $currentRoute === 'user.sa.system-settings.index' && request('tab') === 'pos-api' ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'pos-api']) }}">
        <i class="ri-plug-line"></i> <span>Integrasi POS</span>
    </a>

    <a class="nav-link menu-link{{ $currentRoute === 'user.sa.system-settings.index' && request('tab') === 'recruitment-api' ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'recruitment-api']) }}">
        <i class="ri-user-search-line"></i> <span>Integrasi Recruitment</span>
    </a>

    <a class="nav-link menu-link{{ $currentRoute === 'user.sa.system-settings.index' && request('tab') === 'qr' ? ' active' : '' }}"
       href="{{ route('user.sa.system-settings.index', ['userId' => $userId, 'tab' => 'qr']) }}">
        <i class="ri-qr-code-line"></i> <span>Logo QR</span>
    </a>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 5 — LOG & MONITORING
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Log & Monitoring</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.security-report.']) ? ' active' : '' }}"
       href="{{ route('user.sa.security-report.index', ['userId' => $userId]) }}">
        <i class="ri-shield-check-line"></i><span>Laporan Keamanan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.login-activities.']) ? ' active' : '' }}"
       href="{{ route('user.sa.login-activities.index', ['userId' => $userId]) }}">
        <i class="ri-shield-keyhole-line"></i><span>Aktivitas Login</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.audit-logs.']) ? ' active' : '' }}"
       href="{{ route('user.sa.audit-logs.index', ['userId' => $userId]) }}">
        <i class="ri-file-history-line"></i><span>Audit Log</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.system-logs.']) ? ' active' : '' }}"
       href="{{ route('user.sa.system-logs.index', ['userId' => $userId]) }}">
        <i class="ri-bug-line"></i><span>Log Sistem</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.arsip.']) ? ' active' : '' }}"
       href="{{ route('user.arsip.index', ['userId' => $userId]) }}">
        <i class="ri-archive-2-line"></i><span>Arsip &amp; Penutupan Periode</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.password-reset-logs.']) ? ' active' : '' }}"
       href="{{ route('user.sa.password-reset-logs.index', ['userId' => $userId]) }}">
        <i class="ri-lock-password-line"></i><span>Password Reset Log</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.tokens.']) ? ' active' : '' }}"
       href="{{ route('user.sa.tokens.index', ['userId' => $userId]) }}">
        <i class="ri-key-line"></i><span>Token & Sesi</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.failed-jobs.']) ? ' active' : '' }}"
       href="{{ route('user.sa.failed-jobs.index', ['userId' => $userId]) }}">
        <i class="ri-error-warning-line"></i><span>Failed Jobs</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.notifications.']) ? ' active' : '' }}"
       href="{{ route('user.sa.notifications.index', ['userId' => $userId]) }}">
        <i class="ri-notification-badge-line"></i><span>Notifikasi Sistem</span>
    </a>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 6 — SYSTEM TOOLS
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>System Tools</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.config']) ? ' active' : '' }}"
       href="{{ route('system.config') }}">
        <i class="ri-equalizer-line"></i><span>Config</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.ai-providers.']) ? ' active' : '' }}"
       href="{{ route('user.sa.ai-providers.index', ['userId' => $userId]) }}">
        <i class="ri-robot-2-line"></i><span>Pengaturan AI</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.sa.ai-chat.']) ? ' active' : '' }}"
       href="{{ route('user.sa.ai-chat.index', ['userId' => $userId]) }}">
        <i class="ri-chat-history-line"></i><span>Monitoring Chat AI</span>
    </a>
</li>

<li class="menu-title"><span>Tahfidz</span></li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.muqorror.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.muqorror.index', ['userId' => $userId]) }}">
        <i class="ri-book-open-line"></i><span>Muqorror Tahfizh</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.rpp.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.rpp.index', ['userId' => $userId]) }}">
        <i class="ri-file-list-3-line"></i><span>RPP Tahfizh & Iqro’</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.halaqah.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.halaqah.index', ['userId' => $userId]) }}">
        <i class="ri-team-line"></i><span>Halaqah</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.setoran.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.setoran.index', ['userId' => $userId]) }}">
        <i class="ri-file-add-line"></i><span>Setoran & Verifikasi</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.attendance.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.attendance.index', ['userId' => $userId]) }}">
        <i class="ri-calendar-check-line"></i><span>Absensi Halaqah</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.tasmi.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.tasmi.index', ['userId' => $userId]) }}">
        <i class="ri-award-line"></i><span>Tasmi’ & Syahadah</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.monitoring.index', 'user.tahfidz.monitoring.notify']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.monitoring.index', ['userId' => $userId]) }}">
        <i class="ri-line-chart-line"></i><span>Monitoring Tahfidz</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.monitoring.sheet']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.monitoring.sheet', ['userId' => $userId]) }}">
        <i class="ri-file-chart-line"></i><span>Lembar Monitoring</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.gradebook.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.gradebook.index', ['userId' => $userId]) }}">
        <i class="ri-book-3-line"></i><span>Buku Nilai</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.reports.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.reports.index', ['userId' => $userId]) }}">
        <i class="ri-bar-chart-box-line"></i><span>Laporan &amp; Grafik</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.audit.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.audit.index', ['userId' => $userId]) }}">
        <i class="ri-shield-check-line"></i><span>Audit Akhir Tahfidz</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.consistency.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.consistency.index', ['userId' => $userId]) }}">
        <i class="ri-list-check-2"></i><span>Konsistensi Rapor–Leger</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.executive.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.executive.index', ['userId' => $userId]) }}">
        <i class="ri-bar-chart-box-line"></i><span>Laporan Eksekutif</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.interventions.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.interventions.index', ['userId' => $userId]) }}">
        <i class="ri-task-line"></i><span>Tindak Lanjut</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.progress.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.progress.index', ['userId' => $userId]) }}">
        <i class="ri-line-chart-line"></i><span>Progres & Rekap</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.tahfidz.targets.']) ? ' active' : '' }}"
       href="{{ route('user.tahfidz.targets.index', ['userId' => $userId]) }}">
        <i class="ri-focus-3-line"></i><span>Target Hafalan</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.monitoring']) ? ' active' : '' }}"
       href="{{ route('system.monitoring') }}">
        <i class="ri-pulse-line"></i><span>Monitoring</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.maintenance']) ? ' active' : '' }}"
       href="{{ route('system.maintenance') }}">
        <i class="ri-tools-line"></i><span>Maintenance</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.devtools']) ? ' active' : '' }}"
       href="{{ route('system.devtools') }}">
        <i class="ri-code-s-slash-line"></i><span>Dev Tools</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.view-as.']) ? ' active' : '' }}"
       href="{{ route('system.view-as.users') }}">
        <i class="ri-eye-line"></i><span>View As User</span>
    </a>
</li>

{{-- ═══════════════════════════════════════════════════════════════════════════
     SECTION 7 — DATA GLOBAL (monitoring lintas modul)
     ═══════════════════════════════════════════════════════════════════════════ --}}
<li class="menu-title"><span>Data Global</span></li>

{{-- Disembunyikan dulu: fungsi menu belum maksimal, tampilkan kembali dengan
     menghapus baris @if(false) dan @endif pasangannya. --}}
@if(false)
<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['user.approvals.']) ? ' active' : '' }}"
       href="{{ route('user.approvals.index', ['userId' => $userId]) }}">
        <i class="ri-check-double-line"></i><span>Approval Center</span>
    @include('layouts.sidebar.partials.indicator-badge', ['key' => 'approvals', 'title' => 'Permintaan menunggu persetujuan'])</a>
</li>
@endif

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.violations.']) ? ' active' : '' }}"
       href="{{ route('system.violations.index') }}">
        <i class="ri-alert-line"></i><span>Semua Pelanggaran</span>
    </a>
</li>

<li class="nav-item">
    <a class="nav-link menu-link{{ isActiveAny($currentRoute, ['system.permits.']) ? ' active' : '' }}"
       href="{{ route('system.permits.index') }}">
        <i class="ri-pass-valid-line"></i><span>Semua Perizinan</span>
    </a>
</li>