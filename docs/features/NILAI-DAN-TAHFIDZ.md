# Fitur Nilai & Tahfidz — Referensi Teknis

Dokumen ini menjelaskan **cara kerja modul Nilai (mapel umum) dan Tahfidz** sesuai
kode yang berjalan saat ini (HEAD `d6ddb0d3`, 2026-12-10). Isinya untuk pengembang:
alur data, rumus, guard periode, dan batas akses. Untuk prosedur operasional lihat
[runbook periode nilai](../AUDIT-PERIODE-NILAI-2026-12-05.md).

Daftar isi:

1. [Peta modul](#1-peta-modul)
2. [Konsep dasar](#2-konsep-dasar)
3. [Nilai mapel umum](#3-nilai-mapel-umum)
4. [Leger, rapor, dan publikasi](#4-leger-rapor-dan-publikasi)
5. [Tahfidz — penanda format & bobot](#5-tahfidz--penanda-format--bobot)
6. [Tahfidz — buku nilai halaqah](#6-tahfidz--buku-nilai-halaqah)
7. [Tahfidz — setoran, progres, target](#7-tahfidz--setoran-progres-target)
8. [Tahfidz — tasmi, monitoring, audit](#8-tahfidz--tasmi-monitoring-audit)
9. [Jembatan tahfidz ke rapor](#9-jembatan-tahfidz-ke-rapor)
10. [Guard periode & keamanan data](#10-guard-periode--keamanan-data)
11. [Matriks akses](#11-matriks-akses)
12. [Tabel & service penting](#12-tabel--service-penting)
13. [Aturan yang tidak boleh dilanggar](#13-aturan-yang-tidak-boleh-dilanggar)

---

## 1. Peta modul

| Menu sidebar | Route | Controller | Fungsi |
|---|---|---|---|
| Data Nilai | `user.schools.nilai.*` | `NilaiController` | Daftar rombel + status kelengkapan nilai (departemen) |
| Buku Nilai Koordinator | `user.schools.guru-mapel.koordinator` | `NilaiGuruController@coordinatorIndex` | Buku guru rumpun yang dikoordinasikan |
| Buku Nilai Saya | `user.schools.guru-mapel.*` | `NilaiGuruController` | Wizard 1–6 per buku (guru mapel) |
| Leger & Cetak Rapor | `user.schools.nilai-kelas.*` | `NilaiKelasController` | Leger STS/SAS, rapor, cetak, publikasi |
| Modul Tahfidz | `user.tahfidz.*` | `App\Http\Controllers\Tahfidz\*` | Halaqah, setoran, buku nilai, tasmi, audit |
| Format Penilaian Mapel | `user.tahfidz.format.*` | `TahfidzSubjectFormatController` | Penanda `penilaian_format` + bobot NR Final |

Sidebar terbagi dua partial:

- `layouts/sidebar/satuan-pendidikan/partials/modul-nilai.blade.php` — mode `manage`
  (KSP/Waka/TU) atau `read` (koordinator).
- `layouts/sidebar/satuan-pendidikan/partials/modul-tahfidz.blade.php` — mode
  `teacher` (guru halaqah) atau `manage` (koordinator/departemen).

---

## 2. Konsep dasar

### 2.1 Satu periode = TA + semester

Semester adalah **atribut tahun ajaran**, bukan pilihan bebas. Aturannya dipegang satu
service: `App\Services\AcademicPeriodService`.

- `activeAcademicYear()` / `activeAcademicYearId()` — TA dengan `is_active = 1`.
- `activeSemester()` — kolom `semester` pada TA aktif.
- `semesterFor($academicYear, $requested)` — permintaan semester yang **berbeda** dari
  semester TA-nya diabaikan. Tidak ada kombinasi "TA ganjil + semester genap".
- `assertBookWritable()` — dipakai middleware `period.book`.

Akibatnya: setiap daftar buku nilai wajib memfilter **TA + semester**, bukan TA saja.
Ini akar masalah yang didokumentasikan di `docs/AUDIT-PERIODE-NILAI-2026-12-05.md`.

### 2.2 Tiga jenis "buku"

| Objek | Model | Kunci | Dipakai untuk |
|---|---|---|---|
| Buku Admin Guru | `TeacherAdminBook` | guru × mapel × rombel × TA × semester | Mapel umum (wizard 1–6) |
| Buku halaqah | `TahfidzGradebook` | halaqah × mapel tahfidz × TA × semester | Mapel bertanda tahfidz |
| Registrasi rapor | `RaportRegistration` | santri × rombel × TA × semester | Catatan wali, finalisasi, publikasi |

Buku Admin Guru punya `context_key` (hash konteks). Unique index-nya sengaja **belum**
dipasang karena masih ada konteks ganda warisan data lama — lihat §10.4.

### 2.3 Penentuan format tahfidz

Satu-satunya penentu: kolom `subjects.penilaian_format` (`umum` | `tahfidz`), dibaca
oleh `App\Services\TahfidzSubjectResolver::isTahfidz()`.

Pencocokan nama mapel **hanya** untuk menyusun saran di halaman verifikasi
(`suggestByName()`), tidak pernah menentukan perhitungan. Dengan begitu typo nama mapel
tidak bisa menggeser format penilaian secara diam-diam.

Migrasi terkait:

- `2026_11_26_000001_add_penilaian_format_to_subjects_table.php`
- `2026_11_26_000002_backfill_penilaian_format_on_subjects.php`

---

## 3. Nilai mapel umum

### 3.1 Buku Nilai Saya (wizard guru)

`NilaiGuruController::index()` menampilkan dua daftar terpisah:

- buku mapel umum — `TeacherAdminBook` dengan `is_active = 1`, TA + semester aktif;
- buku halaqah — dari `TahfidzGradebookService::bookRowsForTeacher()`.

Buku ganda (`is_active = 0`) disembunyikan dari daftar utama dan dipindah ke tab
**Buku Nilai Lampau** (`lampauBooks()`). Bukunya tetap bisa dibaca, hanya tidak bisa
ditulis.

Wizard per buku (`/guru-mapel/{adminBookId}/w1..w6`):

| Wizard | Isi | Simpan |
|---|---|---|
| W1 | Presensi siswa per pertemuan | `wizard1Store` |
| W2 | Jurnal pembelajaran (TP, materi, pekan efektif) | `wizard2Store` |
| W3 | Nilai sumatif: SH, STS, SAS, NR Final | `wizard3Store` / `autoSave` |
| W4 | Asesmen formatif: LKPD, diskusi, kuis, antarteman | `wizard4Store` |
| W5 | Penghargaan akademik | `wizard5Store` |
| W6 | Catatan guru | `wizard6Store` |

Mapel bertanda tahfidz yang dibuka lewat W1/W3 dialihkan ke varian halaqah
(`wizard1Tahfidz`, `wizard3Tahfidz`). W4 **ditutup** (404) untuk mapel tahfidz karena
asesmen formatif tidak dipakai format itu.

W3 punya beberapa jalur simpan mandiri:

- `wizard3Columns` — tambah/hapus kolom Sumatif Harian (S1–S6 legacy + kolom dinamis).
- `wizard3Components` — komponen STS/SAS (mis. Praktik & Tulis).
- `wizard3Visibility` — kolom yang terlihat di akun wali santri.
- `wizard3PublishMode` — mode publikasi buku.
- `wizard3Bobot` — bobot NR Final (RS/STS/SAS).

### 3.2 Rumus turunan (mapel umum)

Sumber tunggal: `App\Services\SumatifHarianService::applyDerived()`.

```
RS        = rata-rata SH yang terisi (pembagi = jumlah kolom terisi terbanyak)
RSA       = (STS + SAS) / 2                       → SELALU otomatis
NR Murni  = (RS + RSA) / 2                        → SELALU otomatis
Raport STS= (NR Murni + STS) / 2                  → SELALU otomatis
NR Final  = (NR Murni×wRs + STS×wSts + SAS×wSas) / 100
```

Catatan perilaku:

- **RSA dan NR Murni tidak bisa diisi manual.** Isian manual diabaikan dan penanda
  `rsa_manual` / `nr_murni_manual` dilepas (commit `d6ddb0d3`).
- NR Final boleh dikoreksi guru (`nr_final_manual`), termasuk ke angka yang lebih
  kecil dari NR Murni — isian guru dipakai apa adanya.
- NR Final **otomatis** tidak boleh lebih kecil dari NR Murni — bila rumus berbobot
  jatuh di bawahnya, dipakai NR Murni (`NilaiSumatif::calcNrFinalDariMurni()`).
- NR Final otomatis disimpan dalam bentuk angka tampil sesuai aturan pembulatan
  sekolah (mis. 75,75 → 76); NR Murni tetap presisi.
- Bila STS/SAS belum lengkap, NR Final memakai rumus RS biasa (`calcNrFinal()`), jadi
  nilai tidak mendadak kosong.
- Bobot default buku: RS 50, STS 25, SAS 25 (`nr_final_weight_*`).

### 3.3 Nilai murni opsional

`App\Support\NilaiMurniRule::optionalFor()` — gerbang "isi Nilai Murni dulu" dilewati
untuk:

- mapel tahfidz (Tahfidz/Tahfiz/Tahfidzh, dst.),
- Hadits/Hadis/Hadist,
- Bahasa Inggris kelas 1–3 SD.

### 3.4 Pembulatan tampilan

`App\Support\NilaiRounding` — setelan **per satuan pendidikan**, dipakai leger, rapor,
dan ekspor:

- `decimal` — tetap 1 desimal,
- `nearest` (bawaan) — bulat ke terdekat,
- `up` — selalu ke atas.

Nilai tersimpan **tidak** diubah; pembulatan hanya berlaku saat ditampilkan dan saat
total/rata-rata dihitung dari angka tampil.

### 3.5 Kunci nilai turunan

`App\Support\NilaiTurunanLock::forSchool()` — kolom `schools.nilai_turunan_locked`.
Saat aktif, kolom turunan hanya dihitung otomatis dan tidak bisa dikoreksi manual, baik
di W3 maupun tab Mapel pada leger. Nilai yang sudah tersimpan tidak diubah.

### 3.6 Cadangan & pemulihan buku

`App\Services\NilaiBookBackupService`:

- Setiap simpan yang mengubah isi buku mencatat keadaan **sebelum** dan **sesudah**
  (`storeIfChanged`, sumber `sebelum-perubahan` / `setelah-perubahan`).
- Maksimum 60 cadangan per buku (`MAX_PER_BOOK`), yang tertua dibuang.
- Halaman `/guru-mapel/{id}/cadangan` menampilkan riwayat; `cadangan.preview`
  membandingkan isi cadangan dengan nilai sekarang per santri per kolom.
- Pulihkan seluruh buku (`restoreBackup`) atau hanya santri tertentu
  (`restoreBackupStudents`) — santri lain tidak disentuh.
- Setiap pemulihan mencatat log.

Alasan fitur ini ada: FK cascade dan penghapusan kolom dinamis bisa membuang nilai tanpa
satu pun baris `delete()` di aplikasi.

### 3.7 Notifikasi

`App\Services\NilaiPublishNotificationService` — `notifyBookPublished()` /
`notifyBookUpdated()` mengirim notifikasi saat buku dipublikasikan atau berubah.
`NilaiReminderService::countForUser()` memberi badge kelengkapan nilai di sidebar.

---

## 4. Leger, rapor, dan publikasi

`NilaiKelasController` bekerja per **rombel** (`StudyGroup`).

### 4.1 Halaman STS (leger)

`sts()` — tab:

- **Leger** (`tab=leger`) dengan sub-pilihan `leger=sts` / `leger=sas`, filter sumber
  mapel (`semua` / `pondok` / `dinas`).
- **Mapel** (`tab=mapel`, `admin_book_id=...`) — grid nilai per mapel.
  Untuk mapel tahfidz kolomnya NPT, Ziyadah, Rabt, Tikrar, STS, SAS
  (`TahfidzLegerColumns::COLUMNS`).

Endpoint pendukung:

- `stsStore` — simpan nilai dari leger,
- `presensiStore` — presensi kelas,
- `stsColumns` / `stsKomponen` — kolom & komponen,
- `legerSettings`, `nilaiTurunanSettings`, `studentOrderSettings` — setelan tampilan,
- `legerCetak`, `legerDownload` — cetak PDF & unduh Excel.

### 4.2 Rapor

`rapor()` memuat satu rombel untuk satu TA + semester:

- TA arsip menampilkan riwayat kelas **tanpa** filter `is_active`, sehingga rapor TA
  lama tidak kosong setelah kenaikan kelas.
- Daftar & urutan mapel berasal dari **tingkat** (Peta Kurikulum) lewat
  `RaporSubjectOrderService` — semua rombel satu tingkat mencetak mapel yang sama.
  Pengecualian: kelas 11 & 12 (penjurusan) disimpan per rombel.
- Varian dokumen: jenis `sts`/`sas` × bahasa `id`/`ar`/`id-ar`; tata letak per varian
  disimpan di `variant_layouts`.
- Pengaturan tanggal pembagian rapor per sekolah + TA + semester
  (`RaporDistributionSetting::forContext`), tata letak bisa global atau per tingkat.

Endpoint pengaturan: `raporSettings`, `raporLayoutSettings`, `raporMediaSettings`,
`raporSubjectSettings`, `raporWaliTtd`, `raporNote` (catatan wali per santri).

### 4.3 Alur status rapor

```
belum finalisasi → finalized → published → (batal) finalized
```

| Aksi | Method | Efek |
|---|---|---|
| Finalisasi | `raporFinalize` | `status = finalized`, `finalized_at`, `finalized_by` |
| Publikasi | `raporPublish` | `is_published = true`, notifikasi wali, sync kandidat Mumtaz Murtafi (jenis `sas`) |
| Batal publikasi | `raporUnpublish` | kembali `finalized`, `is_published = false`, wali tidak bisa melihat |

Publikasi memperingatkan bila ada nilai di bawah KKTP (`belowKktpMessage`).

### 4.4 Publikasi per buku

`bookPublish` / `bookUnpublish` — publikasi satu buku mapel tanpa memfinalisasi seluruh
rapor. Dipakai saat guru selesai mengisi buku tertentu.

### 4.5 Cetak

- `raporCetak` — satu santri (`resources/views/nilai-kelas/rapor-cetak.blade.php`).
- `raporCetakMassal` — satu rombel.
- `rapor-cetak-bilingual.blade.php` — varian dua bahasa.
- Font Arab dipilih lewat `LjkPdfFonts::useArabicFont($layout['arabic_font'])`.

---

## 5. Tahfidz — penanda format & bobot

### 5.1 Halaman Format Penilaian Mapel

`TahfidzSubjectFormatController::index()` — satu-satunya tempat admin mengubah format:

- daftar mapel bertanda `tahfidz`;
- daftar mapel umum yang namanya mirip tahfidz, dengan skor kemiripan (`saran_skor`)
  sebagai saran;
- panel bobot NR Final per TA.

`update()` mengubah `penilaian_format`. Nilai yang sudah tersimpan **tidak** diubah;
pesan sukses mengingatkan untuk memeriksa ulang buku mapel tersebut.

### 5.2 Bobot NR Final tahfidz

`App\Services\TahfidzWeightService` — bobot milik **departemen**, bukan guru.

- Disimpan per sekolah × TA × semester di `TahfidzWeightSetting`.
- Bawaan (ditetapkan 3 Des 2026), ganjil = genap:

  | NPT | Ziyadah | Rabt | Tikrar | STS | SAS | Total |
  |---:|---:|---:|---:|---:|---:|---:|
  | 25 | 10 | 10 | 10 | 20 | 25 | 100 |

- Buku halaqah menerima **salinan** bobot (`weight_npt`, `weight_ziyadah`, …) agar rapor,
  leger, dan cetak membaca angka yang sama tanpa query tambahan.
- Setelah departemen menyimpan bobot, seluruh buku halaqah di sekolah itu dihitung ulang.
- Hanya `TahfidzAccess::canManageCurriculum()` (Departemen Tahfidz / super admin) yang
  boleh menyimpan; guru mendapat 403.

### 5.3 Validasi bobot

`TahfidzGradebookCalculator::validateWeights()`:

- tiap komponen 0–100;
- **total harus 100** (toleransi 0,01);
- komponen boleh 0 selama total tetap 100.

---

## 6. Tahfidz — buku nilai halaqah

### 6.1 Mengapa berbasis halaqah

Mapel umum: satu buku per guru × mapel × rombel. Tahfidz tidak — daftar santri mengikuti
**keanggotaan halaqah**, karena satu halaqah boleh berisi santri dari beberapa rombel
dalam satu tingkat. Saat masuk rapor, nilai dipetakan kembali ke rombel masing-masing
santri (§9).

Satu halaqah = satu buku. Anggota berstatus `pindah_halaqah` tidak lagi tampil; nilainya
tetap tersimpan di baris lama.

### 6.2 Kolom

| Kolom | Sumber |
|---|---|
| NPT | Capaian halaman ziyadah ÷ target semester × 100 (maks 100) — `tahfidz_progress_recaps`; bila guru mengisi NPT di buku, nilai guru dipakai |
| Ziyadah | Isian guru |
| Rabt | Isian guru |
| Tikrar | Isian guru; bila kosong, rata-rata tikrar dari setoran |
| STS | Isian guru (opsional sampai ujian berlangsung) |
| SAS | Isian guru (opsional sampai ujian berlangsung) |

`TahfidzLegerColumns` menyediakan `npt()` dan `tikrarAverage()` untuk nilai otomatis;
`TahfidzPenilaianController` menampilkan angka otomatis itu agar guru tahu apa yang
masuk NR Final **tanpa** menulisnya ke baris nilai. Baris tersimpan hanya berasal dari
isian guru.

### 6.3 Rumus NR Final tahfidz

`TahfidzGradebookCalculator::calculate()`:

```
NR Final = Σ(nilai × bobot) / Σ(bobot yang terisi)
```

Perbedaan penting dengan mapel umum:

- **Dinormalisasi** terhadap komponen terisi, bukan menuntut semua kolom terisi.
  Ziyadah/Rabt diisi sejak pekan pertama, jadi nilai berjalan tetap muncul.
- STS/SAS opsional (`OPTIONAL_KEYS`): bobotnya hanya ikut bila nilainya ada.
- Bila total bobot terisi 0 → `null` (bukan 0).

Turunan yang disimpan (`apply()`):

- `nr_final` — semua komponen berbobot;
- `rapor_sts` — bobot **tanpa SAS** (angka yang masuk rapor semester ganjil);
- `rapor_sas` — semua komponen berbobot;
- `status_lulus` — `rapor_sts` vs KKM mapel; `null` bila salah satu belum ada (santri
  belum dinilai tidak tampak "tidak lulus").

### 6.4 Halaman

| Halaman | Controller | Isi |
|---|---|---|
| Buku Nilai Tahfidz | `TahfidzPenilaianController` | Grid nilai per halaqah; buku dibuat otomatis saat dibuka (`ensureBooks`) |
| Buku Nilai Halaqah | `TahfidzGradebookController` | Rekap per halaqah dari setoran + nilai tasmi, termasuk cetak |
| W1/W3 varian halaqah | `NilaiGuruController@wizard1Tahfidz`, `wizard3Tahfidz` | Presensi halaqah & nilai dari sisi Buku Nilai Saya |

`ensureBooks()` membuat buku per halaqah per mapel tahfidz. Bila data lama memuat lebih
dari satu mapel tahfidz, tab mapel ditampilkan seperti buku sumatif.

### 6.5 Presensi halaqah

`TahfidzAttendanceController` dan `wizard1StoreTahfidz`. Status yang diterima:

`hadir`, `terlambat`, `izin`, `sakit`, `alpa`, `belum_setor`, `belum_siap`.

`session_type` mengikuti standar absensi halaqah (setoran) agar rekap di menu Absensi
Halaqah tetap konsisten.

---

## 7. Tahfidz — setoran, progres, target

### 7.1 Setoran

`SetoranController` + `TahfidzSetoranBulkController` (Input Setoran Harian).

- Jenis: `ziyadah`, `murajaah`, `tikror`, `robet`.
- Posisi: juz, surah/ayat awal–akhir, halaman/baris awal–akhir.
- Penilaian: `hasil_hafalan` (0–100), `khofi` & `jali` (**jumlah kesalahan**, bukan
  nilai), `nilai_setoran`, `nilai_tikrar`, `nilai_lahn`, `robet_status`.
- Status setoran: `lulus`, `ulang`, `ditunda`; capaian: `tercapai`, `belum_tercapai`,
  `melampaui`.
- Halaqah boleh kosong: guru pengganti mencatat santri yang belum/bukan anggotanya;
  halaqah diisi otomatis bila santri punya.

**Verifikasi:**

- `config('tahfidz.auto_verify_setoran')` (env `TAHFIDZ_AUTO_VERIFY_SETORAN`, bawaan
  `true`) — setoran guru langsung `verified`.
- Setoran `verified` **tidak dapat diedit/dihapus** (403). Pembatalan harus lewat
  jalur admin/audit.
- Input massal dibungkus `TransaksiKunci::jalankan()` (retry otomatis saat SQLite
  terkunci).

### 7.2 Progres & rekap

`TahfidzProgressService`:

- Progres juz hanya memakai setoran **ziyadah** berstatus `lulus` dan `verified`.
  Murajaah & tikror masuk rekap, tetapi tidak menambah halaman baru.
- Status progres per juz: `selesai_ziyadah`, `sudah_tasmi` (tidak turun kembali).
- Rekap semester (`tahfidz_progress_recaps`) menyimpan total halaman ziyadah/murajaah,
  rata-rata nilai, `pencapaian_target_persen`, posisi terakhir, jumlah hadits.
- Target halaman semester = Σ `target_halaman` santri; bila 0, diturunkan dari rentang
  juz target (× 20 halaman).

Rekap dihitung ulang setiap setoran berubah (`recalculateForSetoran`) dan setiap target
diubah (`recalculateStudent`).

### 7.3 Target

`TahfidzTargetController` + `TahfidzTargetService`:

- Target per santri per bulan: `target_halaman`, `target_hadits`, rentang juz.
- `bulkUpdate` mengubah target banyak santri dalam satu halaqah sekaligus.
- `planForGroup()` memberi rencana target per jenjang halaqah.

### 7.4 Mutaba'ah

`MutabaahController` — halaman tersendiri (tidak lagi menempel di input setoran).

Rekaman harian: 5 shalat (status berjamaah), tahajud, dhuha, puasa sunnah, sedekah,
tilawah halaman, tikror mandiri halaman, wirid pagi/sore, catatan musyrif. Ada cetak per
santri.

---

## 8. Tahfidz — tasmi, monitoring, audit

### 8.1 Tasmi' & Syahadah

`TasmiController` — sesi ujian tasmi':

```
Sesi dibuat → tambah peserta → nilai (mustami) → verifikasi peserta
            → cetak instrumen → terbitkan sertifikat → cetak sertifikat
```

- `flow()` — diagram alur.
- `score()` hanya boleh oleh pengelola sesi atau mustami yang ditugaskan.
- `certificates` & `certificateAudit` — daftar dan audit syahadah.

### 8.2 Lembar Monitoring

`TahfidzMonitoringSheetController` — lembar monitoring per halaqah: isi, ubah, cetak
(`sheet-print`). `TahfidzMonitoringController` menandai **Santri Perlu Perhatian**
berdasarkan ambang di `config/tahfidz.php`:

- `inactive_setoran_days` (bawaan 14),
- `inactive_mutabaah_days` (bawaan 7),
- `low_target_percent` (bawaan 50).

`monitoring.notify` mengirim notifikasi tindak lanjut.

### 8.3 Audit & konsistensi

- **Audit Akhir** (`TahfidzAuditController`) — temuan: setoran pending > 7 hari,
  setoran verified tanpa progres, target belum dibuat, mutaba'ah tidak ada.
  `audit.auto-verify` memverifikasi setoran pending secara massal.
- **Konsistensi Rapor–Leger** (`TahfidzConsistencyController`) — membandingkan jumlah
  juz rekap vs progres aktual, dan angka leger vs rapor.
- **Tindak Lanjut** (`TahfidzInterventionController`) — catatan intervensi per santri,
  ditandai selesai (`complete`).
- **Laporan Tahfidz** (`TahfidzExecutiveController`) dan **Laporan Grafik**
  (`TahfidzReportController`) — agregat setoran, presensi, capaian target per bulan.

### 8.4 Perangkat

- **Muqorror Tahfizh** & **RPP Tahfizh/Iqro'** (`TahfidzMasterController`) — CRUD +
  cetak. Menyusun RPP hanya untuk pengelola kurikulum tahfidz/koordinator.
- **Standar Penilaian** & **Pemetaan Surah–Juz** (`TahfidzStandardController`) —
  referensi baca-saja.
- **Halaqah** (`HalaqahController`) — CRUD, anggota (tambah/tarik/keluarkan), target,
  jadwal; impor massal lewat `HalaqahImportController` (unduh template → preview →
  simpan).
- **Profil santri** (`TahfidzSantriController`) — ringkasan per santri dari
  `TahfidzStudentAnalysisService::analyze()`.

---

## 9. Jembatan tahfidz ke rapor

`TahfidzRaporService::scoreFor()` — dipakai rapor mapel tahfidz.

- Sumber nilai **bukan** rata-rata setoran dan **bukan** `admin_nilai_sumatif`.
  Sumbernya buku halaqah (`tahfidz_gradebook_scores`) tempat santri terdaftar pada
  periode tersebut.
- Untuk mapel umum, service meneruskan ke `AcademicNilai::resolveTampil()`.
- `jenis` menentukan angka yang dipakai: `rapor_sts` atau `rapor_sas`.

Konsekuensi yang perlu diingat saat mengubah kode:

1. Santri yang berpindah halaqah di tengah semester dibaca dari halaqah yang aktif pada
   periode itu; nilai halaqah lama tetap ada di baris lama tetapi tidak dipakai.
2. Bila mapel ditandai tahfidz **setelah** nilai mapel umum sudah terisi, nilai umum itu
   tidak otomatis pindah. Perlu pengisian ulang di buku halaqah.
3. Rapor tetap per rombel; tidak ada buku rapor per halaqah.

---

## 10. Guard periode & keamanan data

### 10.1 Middleware `period.book`

`EnsureBookPeriodWritable` membaca `adminBookId` dari route **atau** `admin_book_id`
dari body, lalu memanggil `AcademicPeriodService::assertBookWritable()`.

Route tulis yang dibungkus:

- `nilai` — simpan STS/SAS, kunci/buka kunci buku;
- `nilai-kelas` — simpan nilai, kolom, komponen, setelan leger, seluruh aksi rapor,
  publikasi buku.

Menulis ke buku semester nonaktif → **403**, walau dibuka lewat tautan langsung.

### 10.2 Tahun ajaran terkunci

- `locked_at` terisi → data tidak dapat diubah, **bahkan** bila TA diaktifkan kembali,
  sampai kunci dibuka.
- TA lain yang belum dikunci → arsip berjalan, hanya baca. Pengecualian: dokumen
  kurikulum (`assertNotLocked`) masih bisa disiapkan sebelum aktivasi.

### 10.3 Penyalinan buku

`NilaiKelasController::ensureBooksForSemester()` hanya boleh membuat/menyalin buku untuk
**TA + semester aktif**. Ini pernah menjadi akar data semester lama "kembali" setelah
dibersihkan.

### 10.4 Konteks buku ganda

`php artisan books:merge-contexts` — gabungkan buku dengan konteks sama.

- Jalankan dry-run per sekolah dulu (`--school=<ID>`), perhatikan baris **multi-guru**
  (satu rombel bisa punya 14 buku tahfidz).
- `--apply` hanya pada jendela pemeliharaan.
- Perintah **tidak** mengaktifkan kembali buku yang semesternya tidak sesuai TA.
- Unique index `context_key` baru dipasang setelah duplikasi bersih.

### 10.5 Audit periode

`php artisan akademik:audit-periode [--fix] [--alert]` — dijadwalkan otomatis setiap
Senin 06:45; email hanya dikirim bila ada temuan.

### 10.6 Aturan hapus data

- Hapus mapel **ditolak** bila sudah punya nilai/riwayat pembelajaran (baris placeholder
  kosong tidak dihitung). Arahkan pengguna untuk menonaktifkan mapel.
- Hapus mapel yang lolos akan cascade menghapus buku, nilai, presensi, jurnal, dan
  catatan.
- Buku periode lama tidak dihapus — disembunyikan atau diarsipkan.

### 10.7 Transaksi

Semua penulisan nilai & tahfidz massal memakai `App\Support\TransaksiKunci` (retry
otomatis saat SQLite terkunci), bukan `DB::transaction` langsung.

---

## 11. Matriks akses

| Peran | Buku Nilai Saya | Data Nilai | Leger & Rapor | Buku halaqah | Format & bobot |
|---|---|---|---|---|---|
| Guru mapel | buku sendiri | — | — | — | — |
| Guru tahfidz | buku halaqah sendiri | — | — | halaqah sendiri | — |
| Koordinator rumpun | buku sendiri + rumpun | baca | — | — | — |
| Wali kelas | — | — | leger rombelnya | — | — |
| KSP / Waka / Kurikulum / TU | — | penuh | penuh (finalisasi & publikasi) | — | penuh (bobot) |
| Departemen Tahfidz | — | — | — | semua halaqah | penuh |

Rincian perilaku:

- `NilaiController::index()` — non-privileged diarahkan: wali kelas → leger rombelnya;
  guru mapel → Buku Nilai Saya; guru halaqah → Buku Nilai Saya. Selain itu 403.
- `NilaiKelasController::index()` — wali kelas → rombelnya; akses penuh → rombel pertama
  TA aktif; tanpa rombel → dialihkan ke halaman rombel dengan peringatan (bukan 403).
- Finalisasi & publikasi rapor: hanya akses leger `full` (TU/Kurikulum/Kepala).
- Nomor urut & bobot rapor: hanya TU/KSP/Waka (`canManageNilaiSettings`).
- `TahfidzAccess` — `isDepartment()` (kode `DEP-TAH`), `isSchoolCoordinator()`,
  `canManageCurriculum()`, `canInputSetoran()`, `canVerifySetoran()`,
  `canSubstituteSetoran()`.

---

## 12. Tabel & service penting

### Tabel

| Domain | Tabel |
|---|---|
| Buku mapel | `teacher_admin_books`, `nilai_sumatif`, `nilai_formatif`, `admin_presensi_siswa`, `admin_jurnal_pembelajaran`, `penghargaan_akademik`, `admin_catatan_guru` |
| Cadangan | `nilai_book_backups` |
| Rapor | `raport_registrations`, `rapor_distribution_settings` |
| Halaqah | `tahfidz_groups`, `tahfidz_group_members`, `tahfidz_group_teachers`, `tahfidz_group_attendance` |
| Nilai tahfidz | `tahfidz_gradebooks`, `tahfidz_gradebook_scores`, `tahfidz_weight_settings` |
| Setoran & progres | `tahfidz_setorans`, `tahfidz_juz_progress`, `tahfidz_progress_recaps`, `tahfidz_student_targets`, `tahfidz_mutabaah` |
| Tasmi | `tahfidz_tasmian_sessions` (+ peserta, nilai, sertifikat) |

### Service

| Service | Tanggung jawab |
|---|---|
| `AcademicPeriodService` | Aturan TA/semester & izin tulis |
| `SumatifHarianService` | Kolom SH + semua rumus turunan mapel umum |
| `SumatifKomponenService` | Komponen STS/SAS |
| `GuardianGradeColumnService` | Kolom yang terlihat wali santri |
| `NilaiBookBackupService` | Cadangan & pemulihan buku |
| `NilaiRounding` / `NilaiTurunanLock` / `NilaiMurniRule` | Aturan tampilan & input |
| `RaporPdfService` / `RaporSubjectOrderService` | Susunan & cetak rapor |
| `CoordinatorGradebookService` | Daftar buku koordinator rumpun |
| `TahfidzSubjectResolver` | Satu-satunya penentu format tahfidz |
| `TahfidzWeightService` | Bobot departemen |
| `TahfidzGradebookCalculator` | Rumus NR Final / Rapor STS / Rapor SAS |
| `TahfidzLegerColumns` | Kolom leger + NPT & Tikrar otomatis |
| `TahfidzGradebookService` | Buku halaqah, anggota, akses guru |
| `TahfidzProgressService` | Progres juz & rekap semester |
| `TahfidzTargetService` | Target per santri/halaqah |
| `TahfidzRaporService` | Jembatan nilai halaqah → rapor |
| `TahfidzAccess` | Matriks izin modul tahfidz |

---

## 13. Aturan yang tidak boleh dilanggar

1. Daftar buku nilai memfilter **TA + semester** aktif, bukan TA saja.
2. Semester selalu diturunkan dari baris `academic_years`; permintaan semester berbeda
   diabaikan.
3. Jangan menyalin buku ke semester lain kecuali semester itu periode aktif.
4. Buku periode lama tidak dihapus — diarsipkan/dinonaktifkan.
5. Hapus mapel hanya bila tanpa data siswa; selain itu nonaktifkan.
6. Format tahfidz hanya ditentukan `subjects.penilaian_format` — jangan menambah
   pencocokan nama di jalur perhitungan.
7. Bobot NR Final tahfidz milik departemen; guru tidak boleh mengubahnya.
8. Nilai tahfidz tidak ditulis ke `admin_nilai_sumatif` dan tidak diambil dari rata-rata
   setoran.
9. RSA & NR Murni mapel umum selalu otomatis; hanya NR Final yang boleh dikoreksi.
10. Data yang tidak dikirim editor tidak boleh dihapus permanen — server hanya mengganti
    yang dikirim.
11. Semua penulisan massal lewat `TransaksiKunci`.
12. Jalankan `akademik:audit-periode` sebelum dan sesudah pergantian semester.

---

## Lampiran — perintah terkait

```bash
php artisan akademik:audit-periode              # laporan saja
php artisan akademik:audit-periode --fix        # nonaktifkan buku semester tidak sesuai
php artisan akademik:audit-periode --alert      # mode scheduler (exit gagal bila temuan)
php artisan books:merge-contexts --school=<ID>  # dry-run konteks ganda
php artisan books:merge-contexts --school=<ID> --apply
```

## Referensi

- [ALIM-MOBILE-NILAI-TAHFIDZ-API.md](ALIM-MOBILE-NILAI-TAHFIDZ-API.md) — kontrak API
  mobile (wali santri) untuk nilai, rapor, dan tahfidz.
- `docs/AUDIT-PERIODE-NILAI-2026-12-05.md` — audit & runbook periode nilai.
- `docs/RANCANGAN-JADWAL-TAHFIDZ-2026-11-19.md` — rancangan jadwal tahfidz.
- `docs/ANALISIS-GAP-JADWAL-OTOMATIS-2026-11-19.md` — gap penjadwalan otomatis.
- `config/tahfidz.php` — ambang monitoring & auto-verify setoran.
