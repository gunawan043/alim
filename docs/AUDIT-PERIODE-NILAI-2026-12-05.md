# Audit Periode Nilai & Siklus Mapel — 2026-12-05

Dokumen ini merangkum audit menyeluruh atas masalah yang berulang:

- mapel tidak bisa dinonaktifkan,
- mapel gagal dihapus,
- buku nilai semester tidak aktif tetap muncul di **Buku Nilai Saya**,
- data semester lama “kembali” setelah dibersihkan manual.

Sumber data audit: snapshot produksi `database/alim_prod_snapshot.sqlite` tanggal 2026-12-05.

---

## 1. Ringkasan temuan data

Periode aktif saat audit: **2026/2027 — Ganjil**.

| Temuan | Jumlah |
|---|---:|
| Buku dengan semester ≠ semester TA | 34 |
| Buku tersebut yang masih `is_active = 1` | 4 |
| Konteks buku ganda (mapel + rombel + TA + semester) | 265 |
| Buku berlebih dari konteks ganda | 596 |
| Buku aktif tanpa penugasan mengajar aktif | 906 |
| Buku aktif tanpa `study_group_subjects` aktif | 83 |
| Buku aktif tanpa baris nilai anak | 1.305 |
| Mapel nonaktif yang masih dipakai buku/rombel/jadwal aktif | 0 |
| Nama mapel ganda dalam satu sekolah | 1 sekolah |

34 buku semester genap pada TA ganjil semuanya berada di **SMP IT Putri Abu Hurairah Mataram**, terdiri dari 7A dan 8A. Empat yang masih aktif:

- `92d6eebd-8436-4003-812c-f1a849d8b1ca` — Khot — 8A
- `415c67a4-e7ab-4ca4-8678-bfd6b97f6025` — Khot — 7A
- `7d3f4361-38c9-44a5-a43c-0bfe0002128c` — Liqo Maftuh (Upacara) — 8A
- `8601da66-5e22-46a9-b4e4-017d21f56f7f` — Liqo Maftuh (Upacara) — 7A

---

## 2. Akar masalah

### 2.1 Daftar buku hanya menyaring tahun ajaran, bukan semester

`NilaiGuruController@index` hanya memfilter `academic_year_id`. Akibatnya buku semester genap pada TA ganjil tetap tampil.

Sudah diperbaiki: daftar utama memakai **TA aktif + semester aktif**. Buku periode lain dipindahkan ke tab **Buku Nilai Lampau**.

### 2.2 Leger menyalin buku ke semester yang tidak aktif

`NilaiKelasController::ensureBooksForSemester()` menyalin buku dari semester lain ketika halaman leger dibuka dengan `semester=genap`. Inilah sebab data yang sudah dibersihkan bisa muncul lagi.

Sudah diperbaiki: penyalinan hanya boleh terjadi untuk **TA aktif + semester aktif**.

### 2.3 Mapel tidak bisa dinonaktifkan

Checkbox `is_active` tidak dikirim browser saat tidak dicentang, sehingga `update($data)` tidak pernah mengubah nilainya.

Sudah diperbaiki: controller membaca `$request->boolean('is_active')` pada `store()` dan `update()`.

### 2.4 Mapel gagal dihapus

`jadwal_kbms.subject_id` memakai foreign key tanpa `ON DELETE CASCADE` (NO ACTION). Mapel yang masih terjadwal gagal dihapus.

Sudah diperbaiki: jadwal turunan dibersihkan dalam transaksi sebelum mapel dihapus.

### 2.5 Hapus mapel terlalu berisiko

Setelah foreign key jadwal diperbaiki, hapus mapel akan benar-benar berhasil dan cascade menghapus buku nilai, nilai, presensi, jurnal, dan catatan.

Sudah diperbaiki: hapus mapel sekarang **ditolak** jika mapel sudah punya nilai/riwayat pembelajaran. Baris nilai placeholder kosong tidak dihitung. Pesan mengarahkan pengguna untuk menonaktifkan mapel.

### 2.6 Aturan satu konteks satu buku belum ditegakkan database

Migrasi `add_context_to_teacher_admin_books` sengaja tidak memasang unique index `context_key` saat masih ada konteks ganda. Di snapshot masih ada 265 konteks ganda (596 buku berlebih), sehingga:

- aplikasi menampilkan satu buku hasil dedupe, tetapi data bisa tersebar di beberapa buku;
- unique index konteks belum terpasang;
- perbaikan manual bisa tampak “kembali” karena buku lain pada konteks yang sama masih ada.

Sebagian konteks ganda berasal dari **multi-guru**, terutama Tahfizhul Qur'an (satu rombel bisa punya 14 buku guru). Ini harus direview manual: jangan langsung `--apply` global. Gunakan `--school` per satuan pendidikan dan perhatikan kolom **multi-guru** pada laporan dry-run.

Perbaikan data ini **tidak boleh otomatis** saat deploy. Jalankan `books:merge-contexts` dalam mode dry-run, review, lalu `--apply` pada jendela pemeliharaan.

### 2.7 Perintah penggabungan bisa menghidupkan lagi buku semester lama

`books:merge-contexts` sebelumnya memulihkan semua buku nonaktif yang berisi nilai, tanpa melihat semester TA.

Sudah diperbaiki: hanya buku yang semesternya sesuai TA yang dipulihkan/diaktifkan. Konteks semester lain tetap nonaktif.

---

## 3. Perubahan kode yang sudah diterapkan

### Daftar & tampilan

- `app/Http/Controllers/NilaiGuruController.php`
  - daftar utama memfilter TA + semester aktif,
  - tab arsip memuat TA lain dan semester lain pada TA aktif,
  - fallback wizard memilih buku periode aktif.
- `app/Services/CoordinatorGradebookService.php`
  - daftar koordinator memfilter semester.
- `resources/views/nilai-guru/index.blade.php`
  - teks tab arsip diperjelas: periode lain, bukan hanya “sebelumnya”.

### Pencegahan pembuatan data salah

- `app/Http/Controllers/NilaiKelasController.php`
  - `ensureBooksForSemester()` hanya membuat buku untuk TA + semester aktif.
- `app/Http/Middleware/EnsureBookPeriodWritable.php`
  - menolak **tulis** ke buku semester nonaktif walau dibuka lewat tautan langsung.

### Mapel

- `app/Http/Controllers/SubjectController.php`
  - `is_active` benar-benar tersimpan,
  - hapus mapel membersihkan jadwal,
  - hapus mapel ditolak bila ada nilai/riwayat siswa,
  - placeholder nilai kosong tidak dihitung sebagai riwayat.
- `resources/views/subjects/index.blade.php`
  - peringatan hapus mapel diperjelas.

### Konsistensi periode

- `app/Services/AcademicPeriodService.php`
  - menjadi satu sumber aturan semester: `activeSemester()`, `semesterFor()`, `assertBookWritable()`,
  - semester selalu mengikuti TA; permintaan semester yang berbeda diabaikan.
- `app/Http/Controllers/NilaiKelasController.php`
  - memakai service periode yang sama,
  - penyalinan buku hanya untuk TA + semester aktif.
- `app/Http/Controllers/NilaiController.php`
  - semester halaman Data Nilai mengikuti TA yang dipilih; SK tetap menjadi peringatan.
- `app/Http/Controllers/NilaiGuruController.php`
  - daftar dan arsip memakai service periode yang sama.
- `app/Http/Controllers/Kurikulum/RealisasiPembelajaranController.php`
  - jurnal memakai semester dari TA, bukan kombinasi bebas.
- `app/Http/Controllers/Bahasa/BahasaStandardController.php`
  - standar bahasa memakai semester dari TA.
- `app/Http/Controllers/Bahasa/BahasaAcademicController.php`
  - analisis bahasa memakai semester dari TA.
- `app/Services/RaporSubjectOrderService.php`
  - peringatan “mapel tanpa Peta” memfilter semester.

### Guard tulis semua modul nilai

- `app/Http/Middleware/EnsureBookPeriodWritable.php`
  - membaca `adminBookId` dari route **atau** `admin_book_id` dari body,
  - memakai `AcademicPeriodService::assertBookWritable()`.
- `routes/web.php`
  - route tulis `nilai` dan `nilai-kelas` (simpan nilai, kolom, komponen, rapor, publish) dibungkus `period.book`.
- `app/Console/Commands/MergeBookContexts.php`
  - tidak mengaktifkan kembali buku semester yang tidak sesuai TA.

### Audit & pembersihan

- `app/Console/Commands/AuditAcademicPeriod.php`
  - perintah baru `akademik:audit-periode`,
  - `--alert` keluar dengan status gagal bila ada temuan,
  - audit semester SK vs semester TA per sekolah.
- `app/Console/Kernel.php`
  - audit otomatis setiap Senin 06:45 dengan email hanya saat ada temuan.

Contoh:

```bash
# Hanya laporan, tidak mengubah data
php artisan akademik:audit-periode

# Menonaktifkan buku aktif di TA aktif yang semesternya tidak sesuai.
# Data dan nilai tidak dihapus.
php artisan akademik:audit-periode --fix

# Mode untuk scheduler: status gagal bila ada temuan
php artisan akademik:audit-periode --alert
```

---

## 4. Runbook produksi

1. Backup database.
2. Deploy kode terbaru.
3. Jalankan audit kering:
   ```bash
   php artisan akademik:audit-periode
   ```
4. Bersihkan buku semester tidak aktif:
   ```bash
   php artisan akademik:audit-periode --fix
   ```
5. Cek duplikasi konteks per sekolah (jangan langsung semua sekolah):
   ```bash
   php artisan books:merge-contexts --school=<SCHOOL_ID>
   ```
6. Review hasil dry-run — terutama baris **multi-guru** (tahfidz) — lalu pada jendela pemeliharaan:
   ```bash
   php artisan books:merge-contexts --school=<SCHOOL_ID> --apply
   ```
7. Verifikasi:
   - `/schools/guru-mapel` hanya menampilkan semester aktif,
   - tab **Buku Nilai Lampau** menampilkan periode lain,
   - tautan langsung ke buku lama tetap bisa dibaca,
   - coba tulis ke buku semester lama → harus 403.
8. Cek log setelah deploy.

---

## 5. Guardrail agar tidak terulang

- Semua daftar buku nilai wajib memfilter **TA + semester** aktif, bukan TA saja.
- Semua pembuatan buku wajib memakai semester dari baris `academic_years` milik TA tersebut.
- Jangan pernah menyalin buku ke semester lain kecuali semester itu adalah periode aktif.
- Buku periode lama tidak dihapus; disembunyikan atau diarsipkan.
- Hapus mapel hanya untuk mapel tanpa data siswa; selain itu nonaktifkan.
- Audit periode dijalankan sebelum dan sesudah pergantian semester.
- Unique index `context_key` baru boleh dipasang setelah duplikasi konteks bersih.

---

## 6. Risiko sisa

- 265 konteks ganda belum digabung; perbaikan ini memerlukan review manual karena ada potensi bentrok baris nilai.
- 906 buku aktif tanpa penugasan SK dan 83 buku tanpa rombel-mapel aktif adalah temuan kualitas data terpisah; tidak diubah otomatis oleh audit periode.
- Beberapa modul tulis lain (leger/wali) memiliki validasi periode sendiri; middleware semester saat ini melindungi jalur wizard guru mapel. Audit lanjutan disarankan untuk menyatukan seluruh validasi tulis ke satu service periode.
