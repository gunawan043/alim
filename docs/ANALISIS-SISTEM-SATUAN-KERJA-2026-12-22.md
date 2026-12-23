# Analisis Sistem, Peran & Satuan Kerja ALIM — 2026-12-22

Pendamping [`AUDIT-KEAMANAN-2026-12-22.md`](AUDIT-KEAMANAN-2026-12-22.md). Hasil pembacaan statis kode lokal; angka route adalah jumlah deklarasi, bukan hasil `route:list`. Keparahan: **H** = tinggi, **M** = sedang, **L** = rendah.

---

## 1. Peta sistem

### 1.1 Ukuran

| Bagian | Ukuran |
|---|---|
| `app/**/*.php` | 2.124 file (±300 service) |
| `routes/web.php` | 4.579 baris, ±2.592 deklarasi route |
| `routes/api.php` | 536 baris, ±202 route (`mobile/v1` ±143, `sarpras`, `pos/v1`, `recruitment/v1`, `connect/v1`) |
| Route lain | `auth.php` 15, `laboratorium.php` 49, `osipp.php` 47 |

Angka di `CLAUDE.md` (1.756 baris web.php, ~26 service) sudah usang.

### 1.2 Modul (controller)

Akar `app/Http/Controllers/` (Nilai, GTK, Dormitory*, Humas) ditambah sub-namespace: `Api/{Connect,Mobile/V1,Pos,Recruitment,Sarpras}`, `Arsip`, `Auth`, `Bahasa`, `Boarding`, `Dashboard`, `Dormitory`, `Evaluasi`, `Kesiswaan`, `Kurikulum`, `Ljk`, `MasterData`, `Osipp`, `Perpustakaan`, `Personalia`, `Sarpras`, `SatuanKerja`, `Security`, `SuperAdmin`, `System`, `Tahfidz`, `Uks`, `Vendor`, `Waka`.

Letak area di `routes/web.php`: portal wali 489; grup utama `{userId}` 609; tahfidz/perpustakaan/nilai/GTK 743–1150; master data/kurikulum/rekrutmen/payroll/HR 1162–1751; humas 1752–1800; akademik/SK/jadwal/evaluasi 1814–2205; santri/mutasi/kesiswaan/boarding 2206–2550; dashboard 2556–2640; asrama 2647–2991; UKS 2992–3230; broadcast 3335; super admin 3346–3503; sarpras ±3686–4195; system 4388–4411.

### 1.3 Middleware (`app/Http/Kernel.php`)

- **web:** `SchoolContext`, `BindOrganizationContext`, `CheckIpBlocked`, `RestrictAdminIp`, `BlockDangerousUploads`, `WebSecurityHeaders`, CSRF.
- **Grup `{userId}`:** `auth`, `employee.access`, `role.access`, `school.context`, `organization.context`. Akibatnya `school.context` dan `organization.context` berjalan dua kali per request (sekali di grup `web`, sekali di sini). **(L, performa)**
- **Alias izin:** `permission` (`RequirePermission`, snapshot), `personalia.access`, `kurikulum.access`, `sarpras.access`, `lab.access`, `osipp.access`, `gtk.access`, `keamanan.access`, `satuan.feature`, `super.or.system`, serta (baru) `master.write` dan `EnsureDormitoryAccess`.

### 1.4 Titik lemah arsitektur

| # | Temuan | Lokasi | Kep. |
|---|---|---|---|
| A-1 | Otorisasi tidak default-deny: 707 route (335 tulis) tanpa izin. Pola akses tersebar (role Spatie, substring jabatan, `head_id`, snapshot). | lihat audit | H |
| A-2 | Controller raksasa: `NilaiGuruController` 4.116 baris, `GtkWizardController` 3.781, `NilaiKelasController` 3.701, `DormitoryPermitController` 2.145, `InstitutionDecreeController` 1.708, `SuperAdmin/SystemSettingController` 1.591, `JadwalKbmController` 1.517, `Kurikulum/KurikulumController` 1.470, `LabController` 1.371, `AbsensiHarianController` 1.302. | `app/Http/Controllers` | M |
| A-3 | Duplikat macOS: 43 di `app/` (mis. `NilaiKelasController 2–6.php`, `Tahfidz/* 2.php`, `Models/School 2.php`), `routes/web 2.php`, `web 3.php`, `web.php.bak.*`, 17 view `* 2.blade.php`. Tidak dimuat PSR-4, tetapi mudah salah edit dan mengotori pencarian. | — | M |
| A-4 | Logika & query di view: `layouts/sidebar.blade.php:51-509` menjalankan banyak query di setiap render; widget dashboard berupa file PHP yang di-`require` dalam scope controller (`DashboardController.php:377-435`). | — | M |
| A-5 | Dashboard menghitung ±18 kelompok statistik untuk semua role tanpa cache (`Dashboard/DashboardAnalyticsService.php:28-53`); query sekolah/jabatan diulang per widget (`DashboardController.php:391-394`); pesan exception mentah bisa tampil (baris 401). | — | M |
| A-6 | `System/SystemDashboardController.php:240-243`: 7 query `whereDate` pada `activity_log` (tidak memakai index). | — | L |
| A-7 | `HomeController.php:74` memeriksa role `'Satuan Pendidikan Pendidikan'` (salah ketik, cabang mati); role "Satuan Pendidikan" sampai ke dashboardnya hanya karena substring "pendidik". | — | L |
| A-8 | Pemegang role "Super Admin" yang bukan `is_system_admin` tidak mendapat sidebar super-admin (tidak ada di `roleFolderMap`). | `layouts/sidebar.blade.php` | L |
| A-9 | `layouts/sidebar-arsip/`, `system/_placeholder`, `super-admin/sidebar-menus` tampak yatim. | views | L |

Index tabel utama (audit_logs, gtk_employments, notifications_universal, study_groups, humas_announcements, dormitory_permits/residents, login_activities) sudah ada; perlu slow-query log produksi untuk temuan index berikutnya.

---

## 2. Peran & izin

### 2.1 Lapisan otorisasi

1. **Spatie roles** (unit kerja): Super Admin, Pimpinan, Satuan Pendidikan, Asrama, UKS, Departemen Tahfidz, Departemen Bahasa, Perpustakaan, Operator Perpustakaan Santri, Operator Asrama Santri, Satuan Keamanan, Humas Personalia, Unit Rumah Tangga, Keuangan, Teknologi Informasi, Unit Pelayanan Gizi. Setiap role punya `level` (makin kecil makin tinggi).
2. **Snapshot permission** (`app/Authorization`, dibekukan v1): `AuthorizationManager::allows()` → snapshot per user/organisasi/periode. Provider ditemukan otomatis (`AuthorizationServiceProvider.php:75-101`): Academic, Administration, Attendance, Dormitory, Finance, Gtk, Library, Payroll, Ppdb, Report, Role, Student, Tahfidz, dll. Izin **terutama diturunkan dari level role**, mis. `GtkPermissionProvider.php:36-97` (≤10 delete/approve, ≤6 assign, ≤2 transfer; tugas tambahan aktif apa pun memberi `gtk.assign`); `DormitoryPermissionProvider` level ≤4 → `dormitory-master-all-access`.
3. **Jabatan** (`structural_positions`, `JenisGtkSeeder`): Mudir, Wadir 1/2, Kepala/Wakil Satuan Pendidikan, Guru (Umum, Agama, Hadits, Bahasa Arab, Tahfidz), Kepala TU/TU, Bendahara, Kepala/Wakil Asrama, TU Asrama, Staf Perizinan, Musrif/Musrifah, Kepala/Staf UKS, Kepala URT, Koordinator Sarpras, Kepala Humas/Personalia, Kepala Departemen Tahfidz/Bahasa, Koordinator Perpustakaan, Kepala Keamanan, Kepala TI, Kepala Gizi. Jabatan → role disinkronkan oleh `GtkEmploymentObserver` (karena itu S-04 kritis).
4. **Tugas tambahan** (`gtk_additional_tasks`, `other_teacher_tasks`): wali kelas, koordinator kurikulum, staf asrama, admin UKS, dsb. Dipakai sidebar dan beberapa middleware (`EnsureSatuanPendidikanFeature`, `EnsureSarprasAccess`).
5. **Cek langsung**: `Dormitory.head_id`, `School.principal_user_id`, `RoomSupervisor`, `DormitoryWing.supervisor_id`.

**Masalah (H):** tidak ada peta terpusat *jabatan → izin*. Efek jabatan datang dari role, provider yang mencocokkan substring jabatan (mis. `TeacherAttendanceManualProvider` "wakasek"), dan cek `head_id`. Akibatnya satu kebijakan bisa berbeda antara sidebar, middleware, dan controller ("menu tampil tapi 403" — sudah beberapa kali ditambal di kode).

**Catatan lain:** `canPermission()` tetap true untuk admin saat View-As (bertentangan dengan CLAUDE.md); `canAccessUser` pada Login-As mengizinkan `userId` apa pun; `menu_allowed()` dan `school_supports_boarding()` fail-open (`app/Authorization/helpers.php`).

### 2.2 Pemilihan sidebar (`layouts/sidebar.blade.php`)

1. View-As (556–567) → sidebar role yang disimulasikan.
2. `is_system_admin` → sidebar super-admin (573–575).
3. Selain itu (582–671): gabungan folder semua role user, role tersirat dari `head_id`/`principal_user_id` (100–138), menu guru bila mengajar (607–618), sidebar tugas tambahan dengan deduplikasi (627–671).
4. Fallback (674+).

---

## 3. Satuan kerja (WorkUnit) dan pembatasan data

### 3.1 Model relasi

```
WorkUnit (parent_id → hierarki: pondok ▸ unit/sekolah ▸ sub-unit)
 ├─ School (work_unit_id)  ── SchoolUnitLink (sekolah primer ↔ operasional)
 │    ├─ GradeLevel, StudyGroup (rombel; homeroom_teacher_id)   [global scope school_context]
 │    ├─ Student (school_id)                                    [global scope school_context]
 │    └─ GtkEmployment (school_id, jabatan_id, study_group_id)
 ├─ Dormitory (work_unit_id, school_id, head_id, gender)
 │    ├─ DormitoryWing (supervisor_id = wali asrama/gedung)
 │    ├─ DormitoryRoom ── RoomSupervisor (wali kamar/musyrif)
 │    ├─ DormitoryResident (student_id, room_id, is_active)
 │    └─ DormitoryStaffAssignment (user_id = staf asrama)
 ├─ GtkWorkUnit (user_id ↔ work_unit_id, position_id/jabatan, is_primary)
 └─ StructuralAssignment (school_id, jabatan struktural)
```

- Seorang pegawai bisa punya **beberapa penempatan** (`GtkWorkUnit`) dan satu `employment` utama. Dashboard/konfigurasi widget hanya memakai **employment pertama** (`DashboardController.php:201-214`) — **M**: pegawai rangkap (mis. guru + musyrif) melihat dashboard yang tidak lengkap.
- Sekolah dan asrama terhubung lewat `school_id` asrama dan `SchoolUnitLink`; satuan kerja "Asrama PPS" berbeda dari "PPS Diniyah" tetapi satu satuan pendidikan (dicatat di `User::canAccessDormitory`).

### 3.2 Bagaimana konteks sekolah ditentukan

`SchoolContextMiddleware`:
1. Izin `view_global_school_data` → tampilan global; Super Admin memilih sekolah lewat sesi `sa_school_id`.
2. Pegawai biasa: `getUserSchool` (144) → `TeacherWorkspace::preferredSchoolId` (150) → `DormitorySchool` (160) → **null**.
3. `SchoolGroupService.php:266-295`: employment → kepala sekolah → satuan kerja utama.
4. `BindOrganizationContext` menambah tahun ajaran, dimensi role, tenant ke `OrganizationContext`.

**Masalah (H, = S-14):** null berarti global scope dilewati → pegawai tanpa sekolah terdeteksi melihat data semua sekolah.

### 3.3 Apa yang dibatasi per satuan kerja

| Data | Pembatasan | Kep. |
|---|---|---|
| Student, GradeLevel, StudyGroup | Otomatis (global scope), fail-open bila konteks null | H |
| Asrama (+ penghuni, izin, kunjungan, pelanggaran, broadcast) | Kini terpusat lewat `EnsureDormitoryAccess` (S-06). Di dalam asrama: supervisor kamar mendapat akses **seluruh asrama**, bukan hanya kamarnya | M |
| Pengumuman/Broadcast | Manual di controller; `AnnouncementNotifier::gtkUsers` (149–161) mengabaikan target asrama/kelas sehingga grup `gtk`/`both` menerima se-sekolah | M |
| GTK, absensi, tahfidz, kesehatan, keuangan | Manual per controller; sebagian tanpa filter (lihat S-10–S-13) | H |
| Dashboard | Sekolah dikunci dari konteks (`DashboardContextService.php:254-263`); tanpa kunci → semua sekolah; `studentStats` hanya `schoolIds[0]` (`DashboardAnalyticsService.php:76`); tidak difilter per asrama | M |
| Wali kelas | 4 sumber berbeda digabung (`homeroom_assignments`, `homeroom_teachers`, `gtk_employments.study_group_id`, `study_groups.homeroom_teacher_id`; `DashboardController.php:449-501`); konteks pengumuman hanya memakai sumber terakhir | M |
| Kepala asrama (kebijakan kuota/izin) | `DormitoryPolicyAccess.php:94-102` mencocokkan substring jabatan → kepala asrama mana pun bisa menyetujui di asrama mana pun | H |
| Draft pengumuman di carousel | `DashboardContextService.php:187-200`: `orWhereIn` di level atas membuat draft bisa tampil ke wali kelas | M |

### 3.4 Rekomendasi satuan kerja

1. **Satu resolver akses** `UnitScope` (per user): daftar `school_ids`, `dormitory_ids`, `room_ids`, `study_group_ids`, `work_unit_ids` + flag `isGlobal`, dihitung sekali per request (cache per request) dari employment, penempatan, tugas tambahan, `head_id`, supervisor kamar/gedung. Dipakai bersama oleh middleware, query, dashboard, dan sidebar.
2. Konteks null → hanya boleh bila `isGlobal` (pimpinan pondok, admin); selain itu tolak/arahkan ke pemilih unit.
3. Ganti pencocokan substring jabatan dengan kode jabatan (`structural_positions.code`).
4. Satu sumber wali kelas (tabel penugasan per tahun ajaran), sisanya sinkronisasi.

---

## 4. Dashboard saat ini

- **Pemilihan** (`HomeController.php:42-178`): admin → `system.dashboard`; kepala asrama + kepala sekolah → pemilih; lalu urutan role tetap (Asrama, UKS, Keamanan, Keuangan, Pimpinan, Tahfidz, Humas/Personalia, URT, Sarpras, Administrator); sisanya peta jabatan/substring → `/dashboard/gtk`.
- Dashboard khusus **per role**, bukan per jabatan: asrama, satuan pendidikan, keuangan, pimpinan, tahfidz, personalia, URT, UKS, keamanan, system (`web.php:2556-2634`). Route per jabatan lama hanya redirect ke satuan pendidikan.
- Variasi per jabatan lewat widget `config/dashboard/{role}.php` berdasarkan kode jabatan employment pertama + tugas tambahan (`OtherTeacherTask` diabaikan).
- Kerangka `DashboardPresenter` (KPI 36, temuan 150, grafik 239) sudah ada; carousel info & modal broadcast ada tetapi bermasalah (draft bocor, `recipient_group` tidak difilter, broadcast asrama tampil se-sekolah).
- **Belum punya dashboard:** Departemen Bahasa, Perpustakaan, TI, Gizi, Musyrif/wali kamar (tidak ada label eksplisit di `config/dashboard/asrama.php`), Wali Kelas (hanya widget), Waka (redirect ke satuan pendidikan).

Rencana lengkap ada di `docs/dashboard-jabatan.md`; selisih utamanya: "satu dashboard per jabatan", drill-down, ekspor, dan filter satuan kerja belum terwujud.

---

## 5. Humas: Broadcast, Pengumuman, Slider

| Komponen | Kekurangan |
|---|---|
| `HumasAnnouncementController` | Publish mengirim ulang notifikasi tiap dipanggil (tidak idempoten); tidak ada unpublish/jadwal terbit/preview/editor kaya/statistik baca; pencarian di view tidak diterapkan (25–29); kategori teks bebas ("broadcast" mengubah perilaku); kanal selalu inapp+push (74); `update` menyinkronkan kalender walau draft (121). |
| `BroadcastController` | Langsung terbit tanpa draft/konfirmasi/estimasi penerima; tidak ada edit, batal, pencarian, proteksi klik ganda, pengingat yang belum membaca; target hanya global/sekolah/asrama/kelas. |
| `AnnouncementNotifier` | Loop per penerima di dalam request; `gtkUsers` mengabaikan target asrama/kelas. |
| `DormitoryPostController` | (IDOR sudah ditutup.) Audiens dari request diterima, publish bisa mengirim ulang, duplikasi besar dengan controller Humas. |
| `HumasSliderController` / `SliderScope` | Urutan hanya naik/turun; status "disabled" dihitung per halaman (salah saat paginasi); tautan hanya URL manual (tidak ada pemilih pengumuman); batas 10 slide; tanpa audit. |

**Status tahap C (2026-12-23):**

- **Sudah diperbaiki (akses, S-36):** penerbit tingkat sekolah kini hanya pimpinan satuan atau Tata Usaha, dengan satu aturan (`BroadcastAccess::isSchoolPublisher`) untuk broadcast, pengumuman, dan slider.
- **Pengumuman:**
  - Pencarian kini diterapkan.
  - Publish idempoten: tidak mengirim notifikasi ulang.
  - Ada tombol *Tarik ke draft* (agenda kalender ikut terhapus).
  - Kategori berupa pilihan tetap; `broadcast/darurat` ditolak.
  - Broadcast tidak lagi tercampur di daftar pengumuman.
  - Label berbahasa Indonesia, status *Kedaluwarsa*, thumbnail banner, penanda disematkan, dan tombol terkunci saat dikirim.
- **Broadcast:**
  - Dialog *Tinjau & Kirim* menampilkan target, penerima, kanal, peringatan WhatsApp, dan perkiraan jumlah penerima (`POST broadcasts/estimate`).
  - Kiriman yang sama dalam 2 menit tidak dikirim ulang.
  - Ada pencarian riwayat dan label berbahasa Indonesia.
  - Halaman detail menampilkan persentase baca/konfirmasi dan saringan *belum/sudah dibaca*. Status konfirmasi kini satu query per halaman; sebelumnya satu query per baris.
- **`AnnouncementNotifier`:** GTK untuk target asrama/kelas kini terbatas pada pengurus asrama atau wali kelas, dan tersedia `estimate()`.
- **Slider:** urutan dihitung atas seluruh daftar, bukan per halaman, dan menampilkan posisi tampil (1, 2, …). Slide terbit di luar 10 teratas diberi tanda *Di luar 10 teratas*. Urutan tidak bisa diubah saat disaring status.
- **Informasi Asrama:** pencarian dan publish idempoten.
- **Belum dikerjakan:**
  - Jadwal terbit.
  - Editor kaya dan pratinjau.
  - Statistik baca untuk pengumuman biasa.
  - Pengingat bagi yang belum membaca.
  - Hapus/tarik broadcast sekolah dari menu Broadcast. Sejak broadcast dikeluarkan dari daftar pengumuman, hanya broadcast asrama yang punya tombol hapus.
  - Pemilih pengumuman untuk tautan slider.
  - Pengiriman notifikasi lewat antrean, bukan loop di dalam request.

---

## 6. Super Admin: laporan sistem & keamanan

Status setelah tahap D (2026-12-23). Kolom "Sebelum" = temuan pemetaan awal.

| Fitur | Sebelum | Sekarang | Lokasi |
|---|---|---|---|
| Laporan keamanan | Belum ada | **Baru**: tren login 14 hari (berhasil/gagal/mencurigakan), IP & akun paling sering gagal 7 hari, akun terkunci, IP diblokir, aksi istimewa dari audit log, admin tanpa aplikasi autentikator, jumlah token API aktif. Menu Log & Monitoring › Laporan Keamanan | `SuperAdmin/SystemSecurityReportController`, `Services/Security/SecurityReportService`, `super-admin/security-report/index` |
| Kesehatan sistem (`/system/monitoring`) | **500 di selain MySQL** (`information_schema` tanpa penjaga) | Diperbaiki: metrik per-driver (mysql/mariadb, sqlite, pgsql), tiap metrik dijaga sendiri; 9 pemeriksaan: koneksi DB, cache tulis/baca, folder storage, antrean (job tertua ≥ 15 menit = worker mungkin mati), job gagal 24 jam, disk (< 20 % peringatan, < 10 % bahaya), debug di produksi, APP_KEY, HTTPS | `Services/System/SystemHealthService`, `system/monitoring.blade.php` |
| Audit aksi istimewa | Hanya reset password & impersonasi | `App\Support\AuditTrail::record()` dipanggil di View As (peran, Login As, kembali, Login As ditolak), peran (buat/ubah + selisih izin/hapus), akun (buat/ubah/hapus, peran, status), izin, bersihkan cache, cabut token, failed job (ulang/hapus/kosongkan), terbit pengumuman & kirim broadcast (judul, target, jumlah penerima). Gagal tulis audit tidak menggagalkan aksi | `app/Support/AuditTrail.php` |
| Login As ke admin | Bisa ke System/Super Admin lain | Ditolak + tercatat `view_as.login_as_denied`; View As peran tidak memakai akun System Admin | `System/ViewAsController` |
| Perlindungan IP | Hanya path `login` web | `ip.blocked:api` di route auth API mobile (login, register, google, 2FA, lupa/reset password) → JSON 429 `error.code = IP_BLOCKED` + `Retry-After`. API belum **menghitung** percobaan per IP (wali di jaringan seluler sering berbagi IP NAT); pembatas `throttle:login` tetap ada | `Middleware/CheckIpBlocked.php`, `routes/api.php` |
| Bersihkan cache | `GET` (bisa dipicu tautan) | `POST` + CSRF + audit | `SystemSettingController::clearCache`, tab Cache & Utils |
| Detail audit log, detail aktivitas login | **404 selalu** (parameter `{userId}` terbaca sebagai id) | Diperbaiki | `AuditLogController::show`, `LoginActivityController::show` |
| Izin (permissions) ubah/hapus | **Rusak**: redirect ke route tak ada (500), `{userId}` terbaca sebagai id | Diperbaiki + audit | `PermissionController` |
| Failed jobs ulang/hapus/kosongkan | **Rusak**: tautan GET ke route POST (405), typo `queue..failed`, redirect ke route tak ada, `queue:retry` salah argumen | Diperbaiki: form POST/DELETE + konfirmasi global, audit | `FailedJobController`, `super-admin/failed-jobs/index` |
| Token & sesi: cabut | **Rusak**: JS memanggil `…/revoke` (tak ada) + parameter tergeser | Diperbaiki: form DELETE + audit | `TokenSesiController`, `super-admin/tokens/index` |
| Notifikasi Super Admin tandai/hapus | Parameter tergeser | Diperbaiki | `NotificationUniversalController` |
| Maintenance | Setengah jadi (status + daftar perintah) | Tetap; aksi aman yang ada = Bersihkan cache (POST). Perintah lain sengaja tidak dijalankan dari web | `SystemDashboardController::maintenance` |
| Perangkat/sesi mobile (UI admin) | Belum ada | Sebagian: tab Token & Sesi menampilkan + mencabut token Sanctum (termasuk token HP). Belum ada daftar `user_devices`/push per wali | — |
| Backup database | Belum ada | Belum dikerjakan (butuh keputusan penyimpanan & jadwal di server) | — |
| Approval Center | Disembunyikan `@if(false)` | Tetap disembunyikan: komentar di sidebar menyebut "fungsi menu belum maksimal", dan tabel `approvals` belum ada di DB demo. Butuh keputusan produk sebelum dibuka | `layouts/sidebar/super-admin/sidebar.blade.php:848-857` |

Tes: `tests/Feature/SuperAdmin/{SystemConsoleTest,PrivilegedActionAuditTest,SecurityReportAndIpBlockTest}.php` (18 tes).
