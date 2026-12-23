# Audit Keamanan ALIM — 2026-12-22

**Ruang lingkup:** backend Laravel `alim` (web Blade + API mobile `mobile/v1`), kondisi kode lokal 2026-12-22 (termasuk perubahan yang belum di-commit).
**Metode:** membaca kode, `route:list` lokal, pemindaian heuristik route tanpa izin, tes regresi PHPUnit (SQLite memori). Tidak ada uji dinamis ke server produksi dan tidak memakai akun produksi.
**Melanjutkan:** `SECURITY_FOLLOWUP_2026-12-05.md` (CSP, cookie, webhook, unggahan, dependensi). Temuan yang sudah ditutup di sana tidak diulang.

Singkatan path: `C/` = `app/Http/Controllers/`, `M/` = `C/Api/Mobile/V1/`.

---

## 1. Ringkasan

| Keparahan | Jumlah | Sudah diperbaiki di audit ini |
|---|---|---|
| CRITICAL | 6 | 6 |
| HIGH | 15 | 14 (+1 sebagian: S-10 filter sekolah di controller UKS) |
| MEDIUM | 11 | 1 (+1 sebagian: S-24) |
| LOW | 6 | 0 |

**Gambaran besar otorisasi web.** Dari 2.972 route, 1.218 route terautentikasi hanya memakai middleware konteks (`auth`, `employee.access`, `role.access`, `school.context`, `organization.context`). `role.access` hanya memastikan `{userId}` di URL = pengguna yang login; **bukan** pemeriksaan izin. `employee.access` meloloskan semua role selain "Wali Santri". Akibatnya otorisasi bergantung pada tiap controller, dan pemindaian heuristik menemukan **707 route (335 aksi tulis, 150 controller) tanpa pemeriksaan izin** di middleware maupun controller. Sebagian memang sah (data milik sendiri: todo, sesi, profil). Daftar triase: [`docs/security/route-tanpa-izin-2026-12-22.txt`](security/route-tanpa-izin-2026-12-22.txt).

**Isolasi tenant.** Global scope `school_context` hanya terpasang di `Student`, `GradeLevel`, `StudyGroup` (`app/Providers/AppServiceProvider.php:284-310`). Model lain (pengumuman, asrama, GTK, absensi, tahfidz, kesehatan, keuangan) memfilter secara manual. Bila `schoolContextId` null, scope dilewati: **fail-open** (`app/Http/Middleware/SchoolContextMiddleware.php`). Sejak tahap A (2026-12-23) pegawai yang seluruh perannya tingkat sekolah ditolak bila sekolahnya tidak terdeteksi (S-14); unit pondok tetap lintas sekolah.

---

## 2. Temuan dan status

### CRITICAL

| ID | Lokasi | Masalah | Status |
|---|---|---|---|
| S-01 | `M/AuthController.php` `google()` | Login Google mobile tidak memverifikasi apa pun. `id_token` opsional dan tidak dibaca; akun dicari dari `email`/`google_id` kiriman klien. **Cukup tahu email wali untuk mendapat token Sanctum akunnya.** | **Diperbaiki.** `App\Services\Auth\GoogleIdTokenVerifier` memverifikasi tanda tangan RS256 (JWKS Google, cache 1 jam), `iss`, `aud` ∈ `GOOGLE_MOBILE_CLIENT_IDS`, `exp`, dan `email_verified`. `id_token` wajib. Akun dicocokkan dari klaim `sub`/`email` token, bukan dari body. Email yang sudah terikat `google_id` lain ditolak. Bila client ID kosong, endpoint membalas 503 (fail closed). Tes: `tests/Feature/Auth/GoogleIdTokenVerifierTest.php`, `MobileAuthSprint2Test` (termasuk skenario "email korban di body"). |
| S-02 | `app/Http/Services/WaliSantriService.php` (`requestLinkToStudent`), `M/WaliSantriController.php` | Endpoint lama `wali-santri/link` dan `start-registration`: santri yang belum punya wali langsung ditautkan aktif hanya dengan NIK/`student_id`, tanpa nama ibu, mahrom, atau validasi petugas. | **Diperbaiki.** Penautan pertama kini ditolak 409 `WALI_LINK_VERIFICATION_REQUIRED`; satu-satunya jalur penautan baru adalah `/wali-link` (NISN/NIK + nama ibu, validasi staf untuk non-mahrom). Aplikasi mobile tidak memakai endpoint lama. Tes: `TenantIsolationRegressionTest::test_unclaimed_student_cannot_be_linked_without_family_verification`. |
| S-03 | `C/DormitoryStudentOperatorController.php`, `C/Perpustakaan/LibraryStudentOperatorController.php` | Akun santri operator: username = NIS/NISN dan **password = NIS/NISN**, termasuk saat reset. Role operator lolos `employee.access`. | **Diperbaiki.** Password sementara acak 10 karakter (`App\Support\TemporaryPassword`) ditampilkan sekali ke petugas; reset membuat password acak baru. Teks UI diperbarui. Tes: `LibraryModuleTest` (operator perpustakaan & asrama). **Tindak lanjut produksi:** akun operator lama yang `must_change_password = true` masih memakai NIS; reset lewat tombol "Reset password" atau skrip satu kali. |
| S-04 | `C/SatuanKerja/PositionController.php` `update`/`massUpdate`; `app/Observers/GtkEmploymentObserver.php` | Ubah jabatan tanpa pemeriksaan izin; perubahan `jabatan_id` memicu `syncRoles`. Pegawai bisa menjadikan dirinya pimpinan/Personalia (eskalasi hak). | **Diperbaiki.** Wajib `canPermission('gtk-update')`, anggota satuan kerja yang sama, dan tidak boleh mengubah jabatan sendiri (kecuali Super/System Admin). Tes: `tests/Feature/Security/SatuanKerjaPositionAccessTest.php`. |
| S-05 | `C/AcademicYearController.php`, `C/WorkUnitController.php`, `C/MasterDataController.php` | Tahun ajaran (global), satuan kerja, jenis GTK, master jabatan, tugas tambahan dapat dibuat/diubah/dihapus oleh pegawai mana pun. `toggle-active` tahun ajaran memakai **GET** (bisa dipicu lewat tautan). | **Diperbaiki.** Middleware baru `master.write` (`EnsureMasterDataWriter`): baca tetap terbuka, aksi tulis hanya Super/System Admin (tahun ajaran, satuan kerja) atau role pemilik modul `Humas Personalia`/`Personalia` (master-data). `toggle-active` kini `PATCH` + form CSRF. Tes: `tests/Feature/Security/MasterDataWriteAccessTest.php`. **Keputusan untuk dikonfirmasi:** sebelumnya Kepala Satuan Pendidikan bisa mengganti tahun ajaran aktif seluruh pondok; kini hanya admin. |
| S-06 | `C/DormitoryPostController.php` dan ±200 route `asrama/{asramaUuid}/…` | IDOR asrama: hanya 9 controller asrama memanggil `canAccessDormitory`. Pegawai mana pun bisa membuka, menerbitkan, dan **mem-broadcast ke wali asrama lain** cukup dengan mengganti UUID. | **Diperbaiki.** Middleware `EnsureDormitoryAccess` dipasang di grup `asrama` (semua route `{asramaUuid}`): wajib `User::canAccessDormitory()` atau role `Pimpinan`. (Awalnya memakai izin `dormitory-master-all-access`, diganti di tahap A karena izin itu ikut dimiliki Satuan Pendidikan — lihat S-34.) Celah "staf asrama tanpa konteks sekolah = semua asrama" di `User::canAccessDormitory` juga ditutup (memakai sekolah kepegawaian). Tes: `tests/Feature/Security/DormitoryRouteAccessTest.php` (merah sebelum perbaikan: 200, sesudah: 403). |

### HIGH

| ID | Lokasi | Masalah | Status / rekomendasi |
|---|---|---|---|
| S-07 | `M/DormitoryVisitController.php` `checkIn`/`checkOut` | IDOR: `findOrFail($id)` tanpa cek wali–santri; status bisa diloncati. | **Diperbaiki.** Hanya kunjungan santri milik wali (404 selain itu); check-in hanya dari `approved`, check-out hanya dari `arrived`. Tes: `TenantIsolationRegressionTest::test_guardian_cannot_check_in_or_out_other_guardians_visit`. |
| S-08 | `dormitory/regulations/print|export.blade.php`, `health/counseling-records/edit.blade.php`, `students/show.blade.php` | Stored XSS lewat `{!! !!}` (konten peraturan, textarea konseling bisa ditembus `</textarea>`, nomor KPS/KIP). | **Diperbaiki.** Di-escape (`nl2br(e(...))`, `{{ }}`). Tes: `tests/Feature/Security/StoredXssViewTest.php`. Sisa: `evalusi/review/show.blade.php:119,142` merender HTML soal/pembahasan dari editor kaya; perlu sanitizer HTML (MEDIUM). |
| S-09 | `C/BoardingRegulationController.php` | Simpan/ubah peraturan asrama tanpa pemeriksaan izin. | **Diperbaiki (tahap A).** `App\Support\BoardingRegulationAccess`: tulis hanya admin, role Pimpinan/Asrama/Kepala Asrama/Admin Asrama/Satuan Keamanan, atau kepala asrama (`dormitories.head_id`); tombol tulis disembunyikan untuk yang lain. Sekalian diperbaiki bug fungsional: semua route `/{id}` gagal (pola global UUID → `whereNumber('id')`, parameter `$userId` hilang di tanda tangan metode, form create/edit memakai direktif `@route` yang tidak ada). Tes: `tests/Feature/Security/BoardingRegulationAccessTest.php`. |
| S-10 | `C/Uks/PatientController.php`, `Uks/ClinicController`, `StudentCounselingRecordController`, `StudentHealth*` | Rekam medis dan konseling tanpa cek izin; `findOrFail` tanpa filter sekolah. Grup route `uks` tidak punya middleware sama sekali. | **Sebagian (tahap A).** Middleware `uks.access` (`EnsureUksAccess`) di grup `uks`: admin, role UKS/Kepala UKS/Admin UKS (Putra/Putri)/Admin Kesehatan, atau jabatan/tugas tambahan yang memuat "UKS"/"kesehatan"; Pimpinan hanya baca. Rute konseling lama `/uks/counseling-records` dikecualikan karena alias menu Kesiswaan (lihat S-35). **Sisa:** filter sekolah/sektor di dalam controller UKS (`findOrFail` tanpa filter). Tes: `tests/Feature/Security/UksAccessTest.php`. |
| S-11 | `C/JenjangKarirController.php` (mutasi/promosi termasuk approve), `C/SatuanKerja/TaskController.php` (tugas tambahan) | Tanpa izin. Pegawai bisa menyetujui mutasinya sendiri atau memberi diri tugas "Koordinator Kurikulum"/"Tata Usaha" yang dipakai sebagai dasar akses modul lain. | **Diperbaiki (tahap A).** Jenjang karir: middleware `personalia.owner` (`EnsurePersonaliaOwner`) — hanya admin dan role Humas Personalia/Personalia; setuju/tolak mutasi hanya Kepala Personalia atau Pimpinan (`personalia.owner:head`). Sekalian diperbaiki bug: semua aksi `/{id}` menerima `userId` sebagai `$id` (selalu 404). Tugas tambahan & tugas guru & JP: `authorizeTaskChange()` — pimpinan satuan (kepala/wakil/koordinator kurikulum/kepala TU) anggota satuan kerja itu, Humas Personalia, atau admin; tidak untuk diri sendiri. Tes: `tests/Feature/Security/CareerAndTaskAccessTest.php`. |
| S-12 | `C/ApplicationController.php`, `C/CandidateController.php`, `C/SettingController.php` | Modul rekrutmen (PII, NIK/KK, konversi pelamar jadi GTK) tanpa izin. | **Diperbaiki (tahap A).** Middleware `recruitment.access` (`EnsureRecruitmentAccess`) di grup `recruitment` dan `ats`: admin + Humas Personalia/Personalia; penilai yang ditunjuk (`penilai_id`) hanya boleh membuka dan memberi nilai wawancaranya sendiri. Tes: `tests/Feature/Security/RecruitmentAccessTest.php` (merah sebelum: guru 200). |
| S-13 | `C/StudentMutationOutController.php` (bulk, reject, destroy, letter) | Persetujuan mutasi keluar/dropout santri tanpa izin; filter sekolah hilang saat konteks null. | **Diperbaiki (tahap A).** Simpan, ajukan, ubah surat, hapus, setujui, tolak, aksi massal: wajib konteks sekolah dan pimpinan satuan atau Tata Usaha (admin bebas). **Keputusan produk terbuka:** Staf TU saat ini juga menyetujui (alur kelulusan berjalan begitu); pemisahan pengusul/penyetuju belum diterapkan. Tes: `tests/Feature/Security/StudentMutationAccessTest.php`. |
| S-14 | `app/Http/Middleware/SchoolContextMiddleware.php` | Konteks sekolah **fail-open**: pegawai tanpa sekolah terdeteksi melihat data semua sekolah. | **Diperbaiki sebagian (tahap A).** Pegawai yang seluruh perannya `Satuan Pendidikan`, tanpa sekolah terdeteksi **dan** tanpa penempatan satuan kerja apa pun, kini ditolak 403 (kecuali profil & notifikasi) dengan pesan agar menghubungi TU. Unit pondok tanpa sekolah (URT, Keuangan, UKS, Humas, dst.) tetap lintas sekolah karena memang begitu tugasnya; membatasi mereka perlu keputusan produk. Tes: `tests/Feature/Security/SchoolContextFailClosedTest.php`. |
| S-15 | `app/Services/Wali/WaliLinkService.php:557-561,606-610` | Klaim "ayah/ibu" langsung aktif bila NISN/NIK + nama ibu cocok; identitas akun tidak diverifikasi. | **Keputusan produk.** Saat ini disengaja (lihat CLAUDE.md Alim-Mobile "Gerbang hubungkan anak"). Opsi: OTP ke nomor wali tercatat atau tanggal lahir santri sebagai faktor tambahan. |
| S-16 | `M/MobileMahromController.php:38-70`; `WaliLinkService.php:576-592` | Wali menambah/mengubah mahrom sendiri tanpa persetujuan, padahal daftar itu dipakai untuk auto-approve tautan kerabat dan penjemputan. | Terbuka; rencana: perubahan mahrom dari wali berstatus "menunggu verifikasi" sebelum dipakai auto-approve/penjemputan. |

| S-32 | `M/AuthController.php` `issueMobileToken` | Token mobile mewarisi hak semua peran akun (`effectiveRoles()` + wali, termasuk `*` untuk admin-wali), sehingga GTK yang juga wali membawa hak staf ke API mobile. | **Diperbaiki oleh sesi Alim-Mobile (2026-12-23):** token mobile kini hanya berhak wali (`app/Support/WaliMobileAccess.php`, `EnsureWaliMobile`), tes `MobileStaffGuardianLoginTest`. |
| S-33 | `app/Services/Wali/WaliLinkService.php` `approve()` | Persetujuan tautan wali tidak memeriksa sekolah: pengelola di sekolah A bisa menyetujui tautan santri sekolah B. (Persetujuan diri sendiri sudah ditolak `WALI_LINK_SELF_APPROVAL`.) | **Diperbaiki (tahap A).** `assertActorManagesLink()` di approve/reject/suspend/revoke: selain admin, wajib `WaliLinkAccess::canValidate()` untuk sekolah santri; selain itu 404 `WALI_LINK_NOT_FOUND`. Tes: `WaliLinkApiTest::test_staff_cannot_process_link_of_student_from_other_school`. |
| S-34 | `database/seeders/RoleSeeder.php` + provider izin (`dormitory-master-all-access` level ≤ 4, `dormitory-master-admin-access` level ≤ 6) | `roles.level` di seeder hanya urutan unit (Satuan Pendidikan = 3, Asrama = 4, UKS = 5, …), tetapi provider izin memakainya sebagai hierarki. Akibatnya setiap pegawai Satuan Pendidikan (guru, TU) memegang izin master asrama "semua akses". | **Dimitigasi (tahap A):** gerbang asrama (S-06) tidak lagi memakai izin ini (tes TU level 3 → 403). **Sisa:** audit semua pemakaian `role.level` sebagai hierarki di `app/Authorization/Providers/*` dan ganti dengan daftar role eksplisit. |
| S-36 | `app/Support/BroadcastAccess.php`, `C/HumasAnnouncementController.php::authorizeManage`, `app/Support/SliderScope.php::isSchoolManager` | Broadcast (termasuk WhatsApp/push ke seluruh wali sekolah), pengumuman, dan slider Beranda mobile bisa dibuat dan diterbitkan oleh **setiap** akun ber-role `Satuan Pendidikan` — artinya semua guru. Sidebar hanya menampilkan menunya untuk pimpinan/TU. | **Diperbaiki (tahap C).** Satu aturan `BroadcastAccess::isSchoolPublisher()`: pimpinan satuan (kepala/wakil, atau `schools.principal_user_id`), jabatan Tata Usaha, role Kepala/Wakil Kepala Sekolah/Tata Usaha/Admin Tata Usaha; global tetap Super/System Admin + Humas Personalia. Dipakai ketiga modul. Tes: `tests/Feature/Humas/PublishingAccessTest.php` (guru → 403). |
| S-37 | `C/BroadcastController.php`, `C/HumasAnnouncementController.php::publish`, `C/DormitoryPostController.php::publish`, `app/Services/Broadcast/AnnouncementNotifier.php::gtkUsers` | (1) Publish pengumuman/informasi asrama mengirim ulang notifikasi setiap dipanggil; kirim broadcast tanpa perlindungan klik ganda → WhatsApp/push ganda. (2) Broadcast bertarget asrama/kelas untuk GTK dikirim ke **seluruh** GTK sekolah. (3) Kategori pengumuman teks bebas: menulis `broadcast` memunculkan popup di aplikasi wali tanpa lewat menu Broadcast. | **Diperbaiki (tahap C).** Publish atomik (`markPublished`: update bersyarat `status != published`, notifikasi hanya bila baris berubah); broadcast sama (judul + target + pengirim) dalam 2 menit tidak dikirim ulang; GTK target asrama = pengurus asrama itu, target kelas = wali kelasnya; kategori `broadcast/darurat/emergency` ditolak di form pengumuman & informasi asrama. Tes: `PublishingAccessTest`. |

### MEDIUM

| ID | Lokasi | Masalah |
|---|---|---|
| S-17 | `VerifyCsrfToken::$except = ['api/*']` + `EnsureFrontendRequestsAreStateful` | Permintaan stateful (cookie sesi) ke `api/*` dari origin stateful tidak dicek CSRF. Risiko terbatas pada subdomain same-site; periksa `SANCTUM_STATEFUL_DOMAINS` produksi. |
| S-18 | `C/System/ViewAsController.php` | View-As/Login-As tidak menulis audit log dan tidak menolak target System Admin. **Diperbaiki tahap D (2026-12-23):** semua aksi View As tercatat (`view_as.*`); Login As ke System/Super Admin lain ditolak + tercatat. |
| S-19 | `C/ImpersonateController.php`, `app/Support/GtkAccess.php` | Kepala/Waka bisa masuk penuh ke akun GTK yang memegang izin lebih tinggi (payroll, Personalia). |
| S-20 | `DormitoryPermitController.php:236`, `StudentMahromController.php`, `MobileMahromController.php:59`, `Waka/Surat*Controller` | Dokumen izin, foto mahrom, dan surat disimpan di disk `public` (bisa diunduh tanpa login bila URL diketahui). |
| S-21 | `routes/web.php:4357-4358`, `C/Vendor/Auth/LoginController.php` | Login vendor tanpa `throttle`. |
| S-22 | `WaliSantriService.php:227-258` (`POST santri`, `register_new`) | Wali dapat membuat record santri baru berstatus aktif. |
| S-23 | `C/Sarpras/SarprasMobileSyncController.php:55-80` | `push` sinkronisasi aset tanpa cek izin; token wali lolos `auth:sanctum` di grup sarpras (perlu verifikasi). |
| S-24 | Audit log | Cakupan tidak merata: login gagal/2FA tercatat, tetapi View-As, perubahan role/jabatan, akses data medis, dan publish broadcast tidak. Trait `LogsActivity` hampir tidak dipakai. **Sebagian diperbaiki tahap D:** `AuditTrail::record()` untuk View As, peran, izin, akun (peran/status/buat/hapus), cache, token, failed job, terbit pengumuman & broadcast; dirangkum di Laporan Keamanan. **Belum:** perubahan jabatan (Personalia/satuan kerja) dan akses data medis. |
| S-25 | `evalusi/review/show.blade.php:119,142` | HTML soal/pembahasan dirender mentah (perlu sanitizer). |
| S-35 | `routes/web.php` grup `kesiswaan/counseling-records` (+ alias `/uks/counseling-records`), `C/StudentCounselingRecordController.php` | Catatan konseling santri (data sensitif) tanpa middleware izin; hanya filter konteks. Ditemukan saat S-10. Rekomendasi: kesiswaan/BK/pimpinan satuan + filter sekolah. |
| S-38 | `routes/web.php` grup `laporan` (`UserLaporanController`, `AcademicReportController`, laporan populasi), `Concerns/ResolvesReportScope` | Laporan hanya dibatasi cakupan sekolah/asrama, tanpa pemeriksaan jabatan. Sidebar Satuan Pendidikan menampilkan menu Laporan hanya untuk pimpinan + Kepala TU (`$showLaporan`), tetapi guru mana pun bisa membuka lewat URL, termasuk Laporan GTK (status kepegawaian) dan Keuangan. **Belum diubah** karena butuh keputusan matriks akses: tugas tambahan memakai laporan tertentu (koordinator kurikulum → GTK & akademik, koordinator kesiswaan/ekskul → santri, bendahara → keuangan) dan unit lain (Keuangan, Humas, Gizi, Tahfidz, Bahasa, Perpustakaan) membuka indeks laporan. Usulan: middleware `report.access:{jenis}` dengan peta jenis laporan → jabatan/tugas/role, mengikuti sidebar. |

### LOW

| ID | Lokasi | Masalah |
|---|---|---|
| S-26 | `cookies.txt`, `zdata.txt`, `_dorm_search_results.txt`, `routes/web.php.bak.*`, `phpunit.xml.bak` | Berkas kerja ter-commit (cookie sesi lokal 127.0.0.1, skema DB lengkap). Hapus dari git + `.gitignore`. |
| S-27 | `public/build/libs/ckeditor4/samples/**` | Contoh PHP CKEditor dapat dieksekusi di produksi (`get_magic_quotes_gpc()` fatal di PHP 8 → error). Hapus dari build/deploy. |
| S-28 | `GuardianPortalController.php:436-453` | Token portal di URL, hash tersimpan juga diterima sebagai token, POST tanpa throttle. |
| S-29 | `M/WaliSantriController.php:452-454` | `approval_token` dikembalikan ke pemohon. |
| S-30 | `M/AuthController.php` register/updateProfile | Registrasi tanpa verifikasi HP/email; nama bebas diubah (nama dipakai pencocokan mahrom, lihat S-16). |
| S-31 | `app/Authorization/Services/AuthorizationManager.php:86` | `checkMany` memakai `isset()` pada list berindeks angka → selalu false. Tidak dipakai di mana pun (kode mati); modul Authorization dibekukan. |
| — | duplikat macOS | 43 file `* 2.php`/`* 3.php` di `app/`, 2 di `routes/`, 17 di `resources/views/`. Tidak dimuat PSR-4, tetapi membingungkan dan berisiko salah edit. (Lihat dokumen analisis sistem.) |

### Diperiksa, tidak ditemukan masalah baru

- Reset password web/mobile via OTP: batas percobaan, sekali pakai, token dicabut (mobile).
- 2FA web/mobile: percobaan dibatasi, OTP diklaim atomik.
- `{userId}/wali/*`: `api.user-scope` mencocokkan `userId` dengan pemilik token.
- `/webhook/deploy`: HMAC `hash_equals`, hanya produksi. `/health` hanya status.
- SQL injection: tidak ditemukan input pengguna langsung di `whereRaw`/`DB::raw`/`orderBy` yang dicek.
- Mass assignment: `$guarded = []` hanya di `VendorPortalUser`, `LabModel`, `OsippModel`; tidak ada `create($request->all())`.
- `.env*` berisi rahasia tidak ter-track; `_ignition`/`_boost` ada di `require-dev` (pastikan produksi `composer install --no-dev`).
- Rate limiter `login`, `otp`, `wali-link`, `api` terdefinisi (`RouteServiceProvider`); endpoint auth mobile memakai `throttle:login`.

---

## 3. Perubahan kode audit ini

| Berkas | Perubahan |
|---|---|
| `app/Services/Auth/GoogleIdTokenVerifier.php`, `GoogleIdTokenException.php` (baru) | Verifikasi Google ID token. |
| `config/services.php`, `.env.example`, `.env.production.example` | `services.google_mobile.client_ids` ← `GOOGLE_MOBILE_CLIENT_IDS`. |
| `M/AuthController.php` | `google()` memakai verifier. |
| `app/Http/Services/WaliSantriService.php`, `M/WaliSantriController.php` | Penautan pertama wajib verifikasi (`WALI_LINK_VERIFICATION_REQUIRED`). |
| `app/Support/TemporaryPassword.php` (baru); `C/DormitoryStudentOperatorController.php`; `C/Perpustakaan/LibraryStudentOperatorController.php`; view operator asrama/perpustakaan | Password sementara acak. |
| `C/SatuanKerja/PositionController.php` | `authorizePositionChange()`. |
| `app/Http/Middleware/EnsureMasterDataWriter.php` (baru, alias `master.write`); `app/Http/Kernel.php`; `routes/web.php` (grup `master-data`, `academic-years`, `work-units`) | Data induk hanya diubah admin/pemilik modul. |
| `routes/web.php`, `resources/views/academic-years/{index,show}.blade.php` | `toggle-active` → `PATCH` + form. |
| `app/Http/Middleware/EnsureDormitoryAccess.php` (baru); `routes/web.php` grup `asrama`; `app/Models/User.php` (`canAccessDormitory`) | Gerbang akses asrama terpusat. |
| `M/DormitoryVisitController.php` | Kepemilikan + transisi status kunjungan. |
| 5 view Blade | Escape XSS. |

**Konfigurasi produksi yang dibutuhkan:** isi `GOOGLE_MOBILE_CLIENT_IDS` (client ID OAuth Android/iOS/web yang dipakai `@react-native-google-signin`) sebelum login Google diaktifkan di aplikasi. Saat ini aplikasi belum menampilkan tombol Google, jadi kosong = aman.

**Tes tahap A (2026-12-23):** seluruh `tests/Feature` dijalankan per 30 berkas (356 berkas): 118 kegagalan, semuanya sudah ada tanpa perubahan ini (dibuktikan dengan mematikan gerbang baru dan S-14 lalu menjalankan ulang berkas yang gagal). Satu regresi yang ditemukan (`TopbarNotificationAndWaToggleTest`: pegawai Satuan Pendidikan di satuan kerja non-sekolah) diatasi dengan mempersempit S-14. `tests/Feature/Security` + tes wali: lulus.

**Tes:** semua tes baru/terdampak lulus (lihat daftar di atas). Pada 61 berkas tes terkait asrama ada 20 kegagalan yang **sudah ada sebelum perubahan** (dibuktikan dengan menjalankan ulang tanpa perubahan ini): `AttendanceSyncKehadiranTest`, `DormitoryDailyTaskTest`, `DormitoryProfileAccessTest`, `DormitoryRoomStoreTest`, `LaporanPondokTest`, `SidebarAuditTest`, `StafPerizinanTest`. `ArsipInventarisTest` juga punya 8 kegagalan lama (rapor Arab/`RaporDistributionSetting`) yang tidak menyentuh route yang diubah.

---

## 4. Rekomendasi lanjutan (urut prioritas)

1. **Sisa tahap A:** filter sekolah/sektor di controller UKS (S-10), konseling (S-35), dan audit `role.level` sebagai hierarki (S-34).
2. **S-38 akses laporan per jabatan:** tetapkan matriks jenis laporan → jabatan/tugas tambahan/role (ikuti sidebar), lalu pasang middleware `report.access`.
3. **S-14 lanjutan:** putuskan apakah unit pondok tanpa sekolah tetap lintas sekolah atau wajib memilih sekolah.
4. **Default deny bertahap:** gunakan daftar triase `route-tanpa-izin-2026-12-22.txt`; setiap grup route baru wajib middleware izin; tambah tes "route tanpa izin" yang gagal bila route tulis baru tidak dilindungi.
5. **Sisa S-24:** catat perubahan jabatan (Personalia/satuan kerja) dan akses data medis lewat `AuditTrail::record()`. (View As, peran, publish/broadcast sudah, tahap D.)
6. **S-15/S-16** (keputusan produk) dan **S-20** (berkas sensitif ke disk privat + route unduh berizin).
7. Bersih-bersih repo (S-26, S-27, duplikat macOS).
