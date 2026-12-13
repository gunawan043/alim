# ALIM Mobile — Kontrak API Nilai & Tahfidz (Wali Santri)

Dokumen ini adalah **kontrak nyata** untuk tim aplikasi ALIM Mobile: endpoint nilai, rapor,
dan tahfidz yang tersedia untuk akun wali santri, beserta shape respons **apa adanya yang
dikirim server saat ini** (HEAD `d6ddb0d3`, 2026-12-10).

Bagian yang menggambarkan shape aktual diberi label **[AKTUAL]**. Bagian yang menjelaskan
ketidaksesuaian kode dan usulan perbaikan diberi label **[PERBAIKAN]**.

Untuk model bisnis dan rumus di baliknya, lihat
[NILAI-DAN-TAHFIDZ.md](NILAI-DAN-TAHFIDZ.md). Untuk alur klien umum (login, link wali,
absensi), lihat [ALIM-MOBILE-WALI-GUIDE.md](../ALIM-MOBILE-WALI-GUIDE.md).

---

## 1. Ringkasan endpoint

Base: `/api/mobile/v1`

| # | Method | Path | Ability | Controller |
|---|---|---|---|---|
| 1 | GET | `/santri/{id}/grades` | `grades.read` | `SantriDataController@grades` |
| 2 | GET | `/raport/status` | `raport.read` | `RaportController@status` |
| 3 | GET | `/raport/{student_id}` | `raport.read` | `RaportController@show` |
| 4 | GET | `/{userId}/wali/raport/{student}/pdf` | `raport.read` | `WaliDocumentController@raport` |
| 5 | GET | `/santri/{id}/tahfidz` | `tahfidz.read` | `SantriDataController@tahfidz` |
| 6 | GET | `/tahfidz` | `tahfidz.read` | `TahfidzController@index` |
| 7 | GET | `/tahfidz/progress` | `tahfidz.read` | `TahfidzController@progress` |
| 8 | GET | `/{userId}/wali/tahfidz/certificates/{student}` | `tahfidz.read` | `WaliDocumentController@tahfidzCertificates` |
| 9 | GET | `/{userId}/wali/tahfidz/certificates/{certificate}/pdf` | `tahfidz.read` | `WaliDocumentController@tahfidzCertificate` |
| 10 | GET | `/academic/summary` | `academic.read` | `AcademicController@summary` |

Semua ability di atas sudah otomatis dimiliki role `wali`
(`config/sanctum.php:186`). Tidak perlu grant tambahan.

---

## 2. Autentikasi & konteks sekolah

### 2.1 Middleware

| Grup | Middleware |
|---|---|
| `/santri/*`, `/raport/*`, `/tahfidz/*`, `/academic/*` | `auth:sanctum`, `wali.mobile`, `wali.school.context`, `organization.context` |
| `/{userId}/wali/*` (dokumen) | `auth:sanctum`, `api.user-scope`, `wali.mobile` |

### 2.2 Header `X-Active-School-Id`

`WaliSchoolContextMiddleware` menentukan `schoolContextId` dengan prioritas:

1. Header `X-Active-School-Id` — divalidasi terhadap `wali_santri` aktif milik user.
2. Bila header tidak dikirim: diturunkan dari relasi wali_santri.
3. Bila wali punya **lebih dari satu sekolah** dan tidak ada header → `null`.

**Wajib untuk mobile:**

- Selalu kirim `X-Active-School-Id` setelah wali memilih sekolah
  (`GET /{userId}/wali/schools`).
- Bila header **ada tetapi tidak valid**, konteks tetap `null` — server **tidak** memilih
  sekolah lain secara diam-diam.

### 2.3 Perilaku saat `schoolContextId = null`

| Endpoint | Perilaku |
|---|---|
| `/santri/{id}/grades` | **404** `STUDENT_NOT_FOUND` (`waliHasAccessTo()` menolak bila konteks null) |
| `/santri/{id}/tahfidz` | **404** `STUDENT_NOT_FOUND` |
| `/raport/status` | Tetap berjalan, **tanpa** filter sekolah |
| `/raport/{student_id}` | Tetap berjalan, **tanpa** filter sekolah |
| `/tahfidz` | Tetap berjalan, **tanpa** filter sekolah |
| `/tahfidz/progress` | Tetap berjalan, **tanpa** filter sekolah |

Konsekuensi: endpoint 1 dan 5 **tidak bisa dipakai** sebelum konteks sekolah terbentuk.
Mobile harus menangani dua mode ini secara eksplisit.

---

## 3. Nilai mapel umum

### 3.1 `GET /santri/{id}/grades` [AKTUAL]

Query:

| Param | Tipe | Default |
|---|---|---|
| `academic_year_id` | uuid | TA aktif (`academic_years.is_active`) |

Filter server: hanya buku dengan `teacher_admin_books.published_at` **tidak null**.

Respons `200`:

```json
{
  "success": true,
  "data": {
    "academic_year": { "id": "…", "name": "2026/2027", "semester": "ganjil" },
    "sumatif": [
      {
        "id": "…",
        "mata_pelajaran_id": "…",
        "semester": "ganjil",
        "s1": 85, "s2": 88, "s3": null, "s4": null, "s5": null, "s6": null,
        "sumatif_harian": { "k1": 90 },
        "kolom_sumatif": [
          { "id": "s1", "label": "Sumatif 1", "legacy": true }
        ],
        "rs": 86.5,
        "sts_murni": 80,
        "sts": 82,
        "sas_murni": null,
        "sas": null,
        "rsa": null,
        "nr_murni": null,
        "nr_final": null,
        "keterangan": null
      }
    ],
    "formatif": [
      {
        "id": "…",
        "mata_pelajaran_id": "…",
        "semester": "ganjil",
        "skor_lkpd": 90,
        "skor_diskusi": 85,
        "skor_kuis": 88,
        "skor_antarteman": 80,
        "nr_final": 86,
        "keterangan": null
      }
    ]
  }
}
```

Aturan klien:

- **Semua kolom nilai bersifat opsional.** `GuardianGradeColumnService::filterPayload()`
  memotong key sesuai `teacher_admin_books.guardian_visible_columns`. Key yang mungkin
  hilang: `rs`, `sts_murni`, `sts`, `sas_murni`, `sas`, `rsa`, `nr_murni`, `raport_sts`,
  `nr_final`, `ket`/`keterangan`, dan seluruh blok `s1..s6` + `sumatif_harian` +
  `kolom_sumatif` (bila `sumatif_harian` tidak diizinkan).
- Jangan hard-code 6 kolom Sumatif Harian. Render dari `kolom_sumatif`; nilai ada di
  `sumatif_harian[kolom.id]` untuk kolom dinamis, `s1..s6` untuk kolom legacy.
- `raport_sts` **tidak** dikirim di endpoint ini (hanya di `/raport/{student_id}`).

### 3.2 Aturan nilai turunan [AKTUAL]

Berlaku sejak commit `d6ddb0d3`:

```
RSA        = (STS + SAS) / 2                          → selalu otomatis
NR Murni   = (RS + RSA) / 2                           → selalu otomatis
Raport STS = (NR Murni + STS) / 2                     → selalu otomatis
NR Final   = (NR Murni×wRs + STS×wSts + SAS×wSas)/100 → boleh dikoreksi guru
```

Mobile hanya menampilkan angka. **Jangan** menawarkan input untuk `rsa`, `nr_murni`, atau
`raport_sts`, dan jangan menghitung ulang di klien — server sudah menyimpan hasilnya.

### 3.3 `GET /raport/status` [AKTUAL]

Tanpa parameter. Mengembalikan maksimal **10** registrasi terakhir dengan
`is_published = true`.

```json
{
  "success": true,
  "data": {
    "registrations": [
      {
        "id": "…",
        "student_id": "…",
        "student_name": "…",
        "study_group": "7A",
        "semester": "ganjil",
        "tahun_ajaran": "2026/2027",
        "status": "finalized",
        "status_label": "finalized",
        "is_published": true,
        "pipeline_status": "published",
        "published_at": "2026-12-10T08:00:00+00:00",
        "finalized_at": "2026-12-09T15:00:00+00:00"
      }
    ],
    "is_published": true,
    "tahun_ajaran": "2026/2027"
  }
}
```

**Gunakan `pipeline_status`, bukan `status_label`.** Lihat §6.2: `status_label` tidak
mengenal `draft`, `finalized`, `printed`.

### 3.4 `GET /raport/{student_id}` [AKTUAL]

Tanpa parameter. Mengambil registrasi `is_published = true` **terbaru** untuk santri.

```json
{
  "success": true,
  "data": {
    "registrasi": {
      "id": "…",
      "student_id": "…",
      "student_name": "…",
      "study_group": "7A",
      "semester": "ganjil",
      "tahun_ajaran": "2026/2027",
      "status": "finalized",
      "status_label": "finalized",
      "is_published": true,
      "pipeline_status": "published",
      "published_at": "2026-12-10T08:00:00+00:00",
      "final_score": 87.5,
      "predicate": "A",
      "class_rank": 3,
      "catatan_wali": "…",
      "finalized_at": "2026-12-09T15:00:00+00:00"
    },
    "nilai": [
      {
        "id": "…",
        "subject_name": "Matematika",
        "semester": "ganjil",
        "rs": 86.5, "sts": 82, "raport_sts": 84.25,
        "sas": null, "rsa": null, "nr_murni": null, "nr_final": null,
        "ket": null
      }
    ],
    "pembiasaan": [
      { "id": "…", "skor_doa": 90, "skor_hiwar": 85, "skor_conversation": 88 }
    ],
    "health_check": {
      "checkup_date": "2026-11-01T00:00:00+00:00",
      "checkup_type": "rutin",
      "height_cm": 158, "weight_kg": 47, "bmi": 18.8,
      "bmi_category": "normal",
      "vision_left": "6/6", "vision_right": "6/6",
      "notes": null
    }
  }
}
```

Catatan penting:

- `nilai` **hanya** berisi mapel umum (`admin_nilai_sumatif`). Nilai mapel bertanda
  `tahfidz` **tidak** muncul di sini — lihat §6.1.
- Kolom dipotong oleh aturan kolom terlihat wali, sama seperti `/grades`.
- `health_check` bisa `null`.
- Filter tambahan: hanya baris yang bukunya sudah dipublikasi (`published_at`).

Error:

| HTTP | `error.code` | Kapan |
|---|---|---|
| 403 | `STUDENT_NOT_FOUND` | Tidak ada link wali aktif ke santri ini |
| 403 | `RAPORT_NOT_PUBLISHED` | Registrasi ada, tetapi `is_published = false` |
| 404 | `RAPORT_NOT_FOUND` | Belum ada registrasi sama sekali |

Bentuk error:

```json
{ "success": false, "error": { "code": "RAPORT_NOT_PUBLISHED", "message": "Rapor belum dipublikasikan oleh sekolah." } }
```

### 3.5 `GET /{userId}/wali/raport/{student}/pdf` [AKTUAL]

Query:

| Param | Nilai | Default |
|---|---|---|
| `jenis` | `sts` \| `sas` | `sas` |
| `bahasa` | `id` \| `ar` | `id` |

Mengembalikan PDF (`RaporPdfService::renderSingle`). Registrasi yang dipakai: yang
`is_published = true` **terbaru**, bukan pilihan pengguna. Bila belum ada →
404 `Rapor belum dipublikasikan untuk santri ini.`

---

## 4. Tahfidz

### 4.1 `GET /santri/{id}/tahfidz` [AKTUAL]

Endpoint **paling lengkap** untuk layar Tahfidz. Filter TA: `is_active = true`.
Recap: semester terbaru.

```json
{
  "success": true,
  "data": {
    "academic_year": { "id": "…", "name": "2026/2027", "semester": "ganjil" },
    "target": {
      "juz_start": 1, "juz_end": 3,
      "target_halaman": 60, "target_hadits": 10, "notes": null
    },
    "recap": {
      "total_juz_ziyadah": 2,
      "total_halaman_ziyadah": 41.5,
      "total_juz_murajaah": 1,
      "total_halaman_murajaah": 22.0,
      "total_setoran": 34,
      "total_hari_setoran": 28,
      "rata_rata_nilai": 88.4,
      "pencapaian_target_persen": 69.17,
      "last_position_juz": 3,
      "last_position_halaman": 12.0,
      "total_juz_completed": 1,
      "hadits_count": 4
    },
    "recent_setoran": [
      {
        "id": "…",
        "date": "2026-12-10",
        "type": "ziyadah",
        "type_label": "Ziyadah",
        "juz": 3,
        "halaman_start": 10.0,
        "halaman_end": 12.0,
        "nilai_setoran": 92.5,
        "status": "lulus",
        "status_label": "Lulus",
        "capaian_target": "tercapai"
      }
    ],
    "evaluations": [
      {
        "id": "…",
        "date": "2026-11-20",
        "type": "akhir_semester",
        "type_label": "Akhir Semester",
        "juz_diuji": [1, 2],
        "nilai_tahfizh": 90.0,
        "nilai_tajwid": 88.0,
        "nilai_fashohah": 89.0,
        "nilai_keseluruhan": 89.0,
        "predikat": "jayyid_jiddan",
        "predikat_label": "Jayyid Jiddan",
        "rekomendasi": "…",
        "status": "…"
      }
    ]
  }
}
```

`target`, `recap`, `academic_year` bisa `null`. `recent_setoran` maks 10,
`evaluations` maks 5.

### 4.2 `GET /tahfidz` [AKTUAL]

Riwayat setoran lintas anak. Maks 30, urut tanggal terbaru.

Query: `status` (`lulus` \| `ulang` \| `ditunda`) — opsional.

```json
{
  "success": true,
  "data": {
    "mutabaah": [
      {
        "id": "…",
        "student_name": "…",
        "setoran_date": "2026-12-10",
        "status": "lulus",
        "status_label": "Lulus",
        "juz_number": null,
        "surah_name": null,
        "ayat_from": null,
        "ayat_to": null,
        "nilai": null,
        "catatan": null,
        "musyrif": null,
        "is_verified": null
      }
    ],
    "total": 1
  }
}
```

> **Perhatian.** Tujuh field di atas **selalu `null`** dengan kode saat ini — lihat §6.3.
> Jangan membangun UI dari field tersebut sampai perbaikan diterapkan. Sumber yang benar
> untuk detail setoran adalah `recent_setoran` pada §4.1.
>
> `catatan` juga `null` karena model tidak punya atribut `catatan` (kolomnya
> `catatan_guru`).

Bila wali belum punya santri aktif: `{ "success": true, "data": { "mutabaah": [], "total": 0 } }`.

### 4.3 `GET /tahfidz/progress` [AKTUAL]

Query: `academic_year_id` (uuid) — opsional.

```json
{
  "success": true,
  "data": {
    "juz_progress": [
      {
        "id": "…",
        "student_name": "…",
        "juz_number": 1,
        "status": "selesai_ziyadah",
        "status_label": "Selesai Ziyadah",
        "halaman_completed": 20.0,
        "total_halaman_juz": 20.0,
        "percentage": 100.0,
        "last_setoran_date": "2026-10-02",
        "ziyadah_started_at": "2026-07-20",
        "ziyadah_completed_at": "2026-10-02",
        "avg_nilai_setoran": 89.5
      }
    ]
  }
}
```

Status juz: `belum` → "Belum Mulai", `sedang` → "Sedang Dikerjakan",
`selesai_ziyadah` → "Selesai Ziyadah", `sudah_tasmi` → "Tasmi".

Progres hanya bertambah dari setoran **ziyadah** berstatus `lulus` dan `verified`.

### 4.4 Syahadah

`GET /{userId}/wali/tahfidz/certificates/{student}` [AKTUAL]

```json
{
  "success": true,
  "data": {
    "certificates": [
      {
        "id": "…",
        "certificate_number": "…",
        "type": "…",
        "type_label": "…",
        "issued_date": "2026-11-20",
        "total_juz_completed": 5,
        "nilai_akhir": 90.5,
        "predikat": "Mumtaz"
      }
    ]
  }
}
```

`GET /{userId}/wali/tahfidz/certificates/{certificate}/pdf` [AKTUAL] — mengembalikan PDF
dan menandai sertifikat `is_printed = true` (efek samping, bukan sekadar unduh).

---

## 5. Pendukung

### 5.1 `GET /academic/summary` [AKTUAL]

Ringkasan pembiasaan & penghargaan — **bukan** nilai akademik.

```json
{
  "success": true,
  "data": {
    "pembiasaan_stats": { "avg_doa": 90.0, "avg_hiwar": 85.0, "avg_conversation": 88.0, "total_records": 12 },
    "penghargaan_count": 3,
    "latest_penghargaan": [
      { "id": "…", "student_name": "…", "category": "…", "jujur": 4, "disiplin": 4,
        "peduli": 3, "adab": 4, "kehadiran": 4, "keaktifan": 3,
        "nr_final": 3.8, "ket": null, "created_at": "2026-12-01T00:00:00+00:00" }
    ],
    "pembiasaan_records": [
      { "id": "…", "student_name": "…", "skor_doa": 90, "skor_hiwar": 85,
        "skor_conversation": 88, "total_score": 263.0, "recorded_at": "…" }
    ]
  }
}
```

---

## 6. Ketidaksesuaian kontrak & usulan perbaikan

Semua di bawah ini adalah **bug di server**, bukan sesuatu yang perlu diakali klien.

### 6.1 Nilai tahfidz tidak ada di `/raport/{student_id}`

`RaportController@show` hanya membaca `NilaiSumatif` (`app/Http/Controllers/Api/Mobile/V1/RaportController.php:119`).
Mapel bertanda `tahfidz` dinilai di `tahfidz_gradebook_scores`, jadi barisnya tidak muncul
di `nilai`. Padahal PDF rapor (`WaliDocumentController@raport`) sudah memuatnya lewat
`RaportPdfService` + `TahfidzRaporService`.

**Usulan:** tambahkan blok `nilai_tahfidz[]` pada respons `show()`:

```
student_id, subject_name, halaqah_name,
npt, ziyadah, rabt, tikrar, sts, sas,
rapor_sts, rapor_sas, status_lulus
```

Sumber: `TahfidzRaporService::scoreFor()` / `TahfidzLegerColumns`, dibatasi kolom yang
terlihat wali.

### 6.2 `status_label` rapor tidak lengkap

`raportStatusLabel()` hanya mengenal `registered`, `in_progress`, `completed`,
`published`. Enum sebenarnya: `draft`, `in_progress`, `finalized`, `printed`
(+ `published` dari `is_published`). Nilai lain jatuh ke `default` dan mengirim teks
mentah.

**Sementara di klien:** pakai `pipeline_status`, abaikan `status_label`.
**Usulan:** lengkapi match — `draft` → "Draft", `finalized` → "Finalisasi",
`printed` → "Dicetak", `published` → "Diterbitkan".

### 6.3 `/tahfidz` dan `/tahfidz/progress` membaca kolom yang tidak ada

| Dibaca controller | Kolom sebenarnya di `tahfidz_setorans` |
|---|---|
| `juz_number` | `juz` |
| `surah_name` | `surah_start_name` / `surah_end_name` |
| `ayat_from` / `ayat_to` | `ayat_start` / `ayat_end` |
| `nilai` | `nilai_setoran` |
| `is_verified` | `verification_status === 'verified'` |
| relasi `musyrif` | relasi `teacher` (`teacher_id`) |
| `catatan` | `catatan_guru` |

`with(['musyrif:id,name'])` juga tidak punya relasi di model. Semua field itu menjadi
`null` (Eloquent mengembalikan `null` untuk atribut tak dikenal).

**Usulan:** samakan dengan model; tambahkan `juz`, `surah_start_name`, `ayat_start`,
`ayat_end`, `nilai_setoran`, `verification_status`, `teacher->name`, `catatan_guru`.
Field lama sebaiknya dipertahankan minimal satu rilis agar klien tidak putus, atau
diumumkan sebagai breaking change.

### 6.4 Progres juz bisa basi

`tahfidz:auto-verify-pending` menghitung ulang progres, tetapi command itu **tidak
terjadwal** di `app/Console/Kernel.php`. Setoran `pending` yang diverifikasi manual
langsung di web memang memicu recalculate; verifikasi massal lewat command tidak otomatis
berjalan.

**Usulan:** jadwalkan command tersebut (mis. harian dini hari) atau pastikan setiap jalur
verifikasi memanggil `TahfidzProgressService::recalculateStudent()`.

### 6.5 `/tahfidz` tidak memakai pemeriksaan tenant yang sama

`TahfidzController@index` menyaring `studentIds` per sekolah tetapi tidak memakai
`waliHasAccessTo()`. Perilaku aman secara data, tetapi berbeda dari `/santri/{id}/*`.
Tidak mendesak; catat agar tidak dianggap bug klien saat konteks `null`.

### 6.6 `GET /raport/status` hanya 10 registrasi

Wali dengan riwayat panjang tidak bisa melihat rapor lama dari endpoint ini. Bila mobile
butuh riwayat, perlu parameter `academic_year_id` + pagination.

---

## 7. Panduan pemetaan layar

| Layar mobile | Endpoint utama | Fallback / catatan |
|---|---|---|
| Nilai per mapel | `/santri/{id}/grades` | Render dari `kolom_sumatif`; semua kolom opsional |
| Daftar rapor | `/raport/status` | Pakai `pipeline_status` |
| Detail rapor | `/raport/{student_id}` | Mapel tahfidz belum ada (§6.1) → arahkan ke PDF |
| Unduh rapor | `/{userId}/wali/raport/{student}/pdf` | `jenis` & `bahasa` |
| Ringkasan tahfidz | `/santri/{id}/tahfidz` | Sumber utama; target + recap + evaluasi |
| Riwayat setoran | `/tahfidz` | Hanya `student_name`, `setoran_date`, `status` yang valid (§6.3) |
| Progres 30 juz | `/tahfidz/progress` | Bisa basi (§6.4) |
| Syahadah | `/{userId}/wali/tahfidz/certificates/{student}` | PDF menandai `is_printed` |
| Pembiasaan | `/academic/summary` | Bukan nilai akademik |

### Urutan panggilan yang disarankan

```
login → GET /{userId}/wali/schools → pilih sekolah → set X-Active-School-Id
      → GET /santri (daftar anak) → pilih santri
      → GET /santri/{id}/grades
      → GET /raport/status → GET /raport/{student_id}
      → GET /santri/{id}/tahfidz → GET /tahfidz/progress
```

---

## 8. Daftar periksa integrasi

- [ ] `X-Active-School-Id` dikirim di setiap request setelah pemilihan sekolah.
- [ ] Kondisi `schoolContextId = null` ditangani (§2.3) — jangan tampilkan "data kosong",
      tampilkan ajakan memilih sekolah.
- [ ] Semua kolom nilai diperlakukan opsional; UI tidak runtuh saat key hilang.
- [ ] `kolom_sumatif` dipakai untuk merender kolom Sumatif Harian.
- [ ] `pipeline_status` dipakai, bukan `status_label`.
- [ ] Tidak ada input untuk `rsa`, `nr_murni`, `raport_sts`.
- [ ] Field setoran di `/tahfidz` yang bernilai `null` tidak ditampilkan sebagai data
      (§6.3).
- [ ] Nilai tahfidz di layar rapor diambil dari PDF sampai §6.1 diperbaiki.
- [ ] Tombol unduh syahadah dianggap aksi yang mengubah status (`is_printed`).

---

## Referensi kode

| Berkas | Isi |
|---|---|
| `routes/api.php:79` | Prefix `mobile/v1` |
| `routes/api.php:176` | Grup `santri`/`raport`/`tahfidz` dengan `wali.school.context` |
| `routes/api.php:127` | Grup `{userId}/wali` (dokumen) |
| `app/Http/Middleware/WaliSchoolContextMiddleware.php` | Resolusi `schoolContextId` |
| `config/sanctum.php:115` | Katalog ability + role `wali` |
| `app/Services/GuardianGradeColumnService.php` | Pemotongan kolom untuk wali |
| `app/Services/SumatifHarianService.php` | Rumus turunan nilai |
| `app/Http/Controllers/Api/Mobile/V1/TahfidzController.php` | `/tahfidz`, `/tahfidz/progress` |
| `app/Http/Controllers/Api/Mobile/V1/SantriDataController.php` | `/santri/{id}/grades`, `/tahfidz` |
| `app/Http/Controllers/Api/Mobile/V1/RaportController.php` | `/raport/*` |
| `app/Http/Controllers/Api/Mobile/V1/WaliDocumentController.php` | PDF rapor & syahadah |
| `app/Models/TahfidzSetoran.php` | Kolom setoran yang sebenarnya |
