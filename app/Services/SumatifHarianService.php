<?php

namespace App\Services;

use App\Models\NilaiSumatif;
use App\Models\TeacherAdminBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu-satunya sumber aturan untuk Sumatif Harian (SH):
 *  - definisi kolom (S1–S6 legacy + kolom dinamis baru)
 *  - baca/tulis nilai SH per siswa (legacy tetap di kolom s1..s6)
 *  - kalkulasi turunan (RS, RSA, NR Murni, NR Final) yang dipakai
 *    wizard, autosave, grid wali kelas, halaman legacy, dan rekap.
 */
class SumatifHarianService
{
    public const LEGACY_IDS = ['s1', 's2', 's3', 's4', 's5', 's6'];

    /**
     * Definisi kolom default = S1–S6 (kompatibilitas).
     *
     * @return array<int, array{id:string,label:string,legacy:bool}>
     */
    public function defaultColumns(): array
    {
        return array_map(
            fn (string $id) => ['id' => $id, 'label' => 'Sumatif '.substr($id, 1), 'legacy' => true],
            self::LEGACY_IDS
        );
    }

    /**
     * Definisi kolom efektif sebuah buku. Kolom legacy selalu disertakan.
     * Kolom dinamis baru (non-legacy) disimpan di teacher_admin_books.sumatif_columns.
     *
     * @return array<int, array{id:string,label:string,legacy:bool}>
     */
    public function columnsFor(?TeacherAdminBook $book): array
    {
        $columns = [];
        $stored = $book?->sumatif_columns;

        if (is_array($stored)) {
            foreach ($stored as $col) {
                if (! is_array($col)) {
                    continue;
                }
                $id = trim((string) ($col['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $columns[$id] = [
                    'id' => $id,
                    'label' => trim((string) ($col['label'] ?? '')) ?: strtoupper($id),
                    'legacy' => in_array($id, self::LEGACY_IDS, true),
                ];
            }
        }

        foreach (self::LEGACY_IDS as $id) {
            if (! isset($columns[$id])) {
                $columns[$id] = ['id' => $id, 'label' => 'Sumatif '.substr($id, 1), 'legacy' => true];
            }
        }

        return array_values($columns);
    }

    /**
     * Simpan definisi kolom (tambah, rename, hapus, urutkan).
     * Kolom legacy tidak dapat dihapus — selalu dipertahankan.
     * Menghapus kolom dinamis akan membuang nilainya dari JSON semua siswa
     * lalu menghitung ulang nilai turunan.
     *
     * @param  array<int, array{id?:string,label?:string}>  $columns
     * @return array<int, array{id:string,label:string,legacy:bool}>
     */
    public function saveColumns(TeacherAdminBook $book, array $columns): array
    {
        $previousIds = array_column($this->columnsFor($book), 'id');

        $clean = [];
        $seen = [];

        foreach ($columns as $col) {
            if (! is_array($col)) {
                continue;
            }

            $id = trim((string) ($col['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                continue;
            }

            $isLegacy = in_array($id, self::LEGACY_IDS, true);
            // Terima UUID maupun ID aman lain (frontend lama memakai "col-...").
            if (! $isLegacy && ! preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $id)) {
                continue;
            }

            $label = trim((string) ($col['label'] ?? ''));
            $clean[] = ['id' => $id, 'label' => $label !== '' ? $label : strtoupper($id)];
            $seen[$id] = true;
        }

        // Legacy wajib ada.
        foreach (self::LEGACY_IDS as $id) {
            if (! isset($seen[$id])) {
                $clean[] = ['id' => $id, 'label' => 'Sumatif '.substr($id, 1)];
                $seen[$id] = true;
            }
        }

        $removed = array_values(array_diff($previousIds, array_keys($seen)));

        $book->forceFill(['sumatif_columns' => $clean])->save();

        if (! empty($removed)) {
            $this->pruneExtraValues($book->id, $removed);
            $this->recalcByBook($book->fresh());
        }

        return $this->columnsFor($book->fresh());
    }

    /**
     * Nilai efektif semua kolom untuk satu baris: [columnId => float|null].
     * Legacy dibaca dari kolom fisik s1..s6; kolom baru dari JSON sumatif_harian.
     *
     * @param  array<int, array{id:string,label:string,legacy:bool}>  $columns
     * @return array<string, float|null>
     */
    public function valuesFor(?NilaiSumatif $row, array $columns): array
    {
        $extra = $row?->sumatif_harian;
        $extra = is_array($extra) ? $extra : [];

        $values = [];

        foreach ($columns as $col) {
            $id = $col['id'];

            if (in_array($id, self::LEGACY_IDS, true)) {
                $raw = $row?->{$id};
            } else {
                $raw = $extra[$id] ?? null;
            }

            $values[$id] = ($raw === null || $raw === '') ? null : (float) $raw;
        }

        return $values;
    }

    /**
     * RS = rata-rata semua kolom SH yang terisi (legacy + dinamis).
     *
     * @param  array<string, float|int|string|null>  $values
     */
    public function calcRs(array $values, ?int $divisor = null): ?float
    {
        $filled = array_filter(
            $values,
            fn ($v) => $v !== null && $v !== '' && is_numeric($v)
        );

        if (empty($filled)) {
            return null;
        }

        // Pembagi seragam per kelas (bila diberikan) agar santri yang tidak ikut
        // sebagian sumatif tidak mendapat nilai rata-rata yang berbeda pembaginya.
        $divisor = ($divisor !== null && $divisor > 0) ? $divisor : count($filled);

        return round(array_sum($filled) / $divisor, 2);
    }

    /**
     * Pembagi RS seragam per kelas: banyak kolom terisi TERBANYAK di antara santri.
     * Contoh: ada santri mengisi 4 kolom → semua santri dibagi 4.
     */
    public function rsDivisor(TeacherAdminBook $book, ?array $currentValues = null, ?string $currentStudentId = null): int
    {
        $columns = $this->columnsFor($book);

        $max = $currentValues !== null ? $this->filledColumnCount($currentValues) : 0;

        NilaiSumatif::where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->get()
            ->each(function (NilaiSumatif $row) use ($columns, $currentStudentId, &$max) {
                if ($currentStudentId !== null && (string) $row->student_id === (string) $currentStudentId) {
                    return;
                }

                $max = max($max, $this->filledColumnCount($this->valuesFor($row, $columns)));
            });

        return max(1, $max);
    }

    protected function filledColumnCount(array $values): int
    {
        return count(array_filter(
            $values,
            fn ($v) => $v !== null && $v !== '' && is_numeric($v)
        ));
    }

    /**
     * Simpan nilai satu siswa secara TERPADU — semua jalur input memakai method ini.
     *
     * @param  array{
     *     sh?: array<string, float|int|string|null>,
     *     sts?: float|int|string|null,
     *     sas?: float|int|string|null,
     *     raport_sts?: float|int|string|null,
     *     nr_final?: float|int|string|null,
     *     ket?: string|null
     * }  $input
     */
    public function upsertSumatif(TeacherAdminBook $book, string $studentId, array $input): NilaiSumatif
    {
        $columns = $this->columnsFor($book);

        // Deteksi apakah input SH disertakan (form lengkap) atau hanya parsial
        // (mis. simpan SAS saja) — agar nilai SH existing tidak tertimpa kosong.
        $hasShInput = array_key_exists('sh', $input) && is_array($input['sh']);
        $shInput = $hasShInput ? $input['sh'] : [];

        if (! $hasShInput) {
            foreach (self::LEGACY_IDS as $id) {
                if (array_key_exists($id, $input)) {
                    $shInput[$id] = $input[$id];
                    $hasShInput = true;
                }
            }
        }

        $row = NilaiSumatif::firstOrNew([
            'admin_book_id' => $book->id,
            'student_id' => $studentId,
            'semester' => $book->semester,
        ]);

        $row->academic_year_id = $book->academic_year_id;

        $values = [];

        if ($hasShInput) {
            $extra = [];
            $existingValues = $this->valuesFor($row, $columns);

            foreach ($columns as $col) {
                $id = $col['id'];

                // Kolom yang tidak disertakan dalam payload dipertahankan.
                // Form lengkap selalu mengirim semua kolom (termasuk kosong),
                // sehingga penghapusan satu sel tetap tersimpan.
                $raw = array_key_exists($id, $shInput)
                    ? $shInput[$id]
                    : ($existingValues[$id] ?? null);
                $val = ($raw === null || $raw === '' || ! is_numeric($raw)) ? null : (float) $raw;
                $values[$id] = $val;

                if (in_array($id, self::LEGACY_IDS, true)) {
                    $row->{$id} = $val;
                } elseif ($val !== null) {
                    $extra[$id] = $val;
                }
            }

            $row->sumatif_harian = ! empty($extra) ? $extra : null;
        } else {
            // Parsial: nilai efektif dari kondisi baris saat ini (termasuk legacy + JSON).
            $values = $this->valuesFor($row, $columns);
        }

        // Komponen STS/SAS per buku (mis. Praktik & Tulis). Bila aktif,
        // nilai akhir sts/sas dihitung dari rata-rata komponen.
        $komponen = app(SumatifKomponenService::class);
        $stsColumns = $komponen->columnsFor($book, 'sts');
        $sasColumns = $komponen->columnsFor($book, 'sas');

        $hasStsInput = array_key_exists('sts', $input);
        $hasSasInput = array_key_exists('sas', $input);

        if (array_key_exists('sts_murni', $input)) {
            $row->sts_murni = $this->numericOrNull($input['sts_murni']);
        }
        if ($hasStsInput && $stsColumns === []) {
            $row->sts = $this->numericOrNull($input['sts']);
        }
        if (array_key_exists('sas_murni', $input)) {
            $row->sas_murni = $this->numericOrNull($input['sas_murni']);
        }
        if ($hasSasInput && $sasColumns === []) {
            $row->sas = $this->numericOrNull($input['sas']);
        }

        foreach (['sts' => $stsColumns, 'sas' => $sasColumns] as $jenis => $columns) {
            if ($columns === []) {
                continue;
            }

            $key = $jenis.'_components';
            $hasInput = array_key_exists($key, $input) && is_array($input[$key]);
            $current = $row->{$key};
            $current = is_array($current) ? $current : [];

            // Jangan menimpa $values milik kolom SH (di atas) — hitungan
            // turunan di applyDerived() butuh nilai SH untuk menghitung RS.
            $komponenValues = [];
            foreach ($columns as $col) {
                $raw = $hasInput
                    ? ($input[$key][$col['id']] ?? null)
                    : ($current[$col['id']] ?? null);
                $komponenValues[$col['id']] = $this->numericOrNull($raw);
            }

            $filled = array_filter($komponenValues, fn ($v) => $v !== null);
            $row->{$key} = $filled !== [] ? $filled : null;
            $row->{$jenis} = $komponen->average($komponenValues, $columns);
        }

        // Raport STS selalu otomatis (rata-rata NR Murni & STS); isian diabaikan.
        if (array_key_exists('raport_sts', $input)) {
            unset($input['raport_sts']);
        }

        // Nilai Murni STS/SAS menjadi isian awal kolom STS/SAS HANYA pada
        // pembaruan parsial yang tidak menyertakan kolom STS/SAS (mis. sync
        // LJK). Bila form mengirim kolom STS/SAS — termasuk saat guru
        // mengosongkannya — isian itu yang dipakai agar penghapusan nilai
        // tidak dibatalkan oleh auto-isi.
        if ($stsColumns === [] && $row->sts === null && ! $hasStsInput && $row->sts_murni !== null) {
            $row->sts = $row->sts_murni;
        }
        if ($sasColumns === [] && $row->sas === null && ! $hasSasInput && $row->sas_murni !== null) {
            $row->sas = $row->sas_murni;
        }

        // RSA selalu otomatis: (STS + SAS) / 2. Isian manual diabaikan dan
        // penanda lama (rsa_manual) dilepas supaya baris ikut rumus baru.
        if (array_key_exists('rsa', $input)) {
            unset($input['rsa']);
        }
        $row->rsa_manual = false;

        // NR Murni selalu otomatis (rata-rata RS & RSA); isian manual diabaikan.
        if (array_key_exists('nr_murni', $input)) {
            $row->nr_murni_manual = false;
        }

        // NR Final manual — pertimbangan akhir guru. Isian kosong = kembali
        // ke rumus otomatis (RS × wRs + STS × wSts + SAS × wSas).
        if (array_key_exists('nr_final', $input)) {
            $nrFinalManual = $this->numericOrNull($input['nr_final']);
            $row->nr_final_manual = $nrFinalManual !== null;

            if ($nrFinalManual !== null) {
                $row->nr_final = $nrFinalManual;
            }
        }

        if (array_key_exists('ket', $input)) {
            $ket = trim((string) ($input['ket'] ?? ''));
            $row->ket = $ket !== '' ? $ket : null;
        }

        // Jumlah hafalan — hanya untuk mapel Hadits. Isian bebas (teks),
        // jadi tidak dibulatkan maupun dipaksa angka.
        if (array_key_exists('jumlah_hafalan', $input)) {
            $hafalan = trim((string) ($input['jumlah_hafalan'] ?? ''));
            $row->jumlah_hafalan = $hafalan !== '' ? $hafalan : null;
        }

        $this->applyDerived($row, $book, $values);

        $row->save();

        return $row;
    }

    /**
     * Hitung ulang nilai turunan dari kondisi baris saat ini.
     * Dipakai setelah perubahan parsial (mis. STS/KKM/bobot).
     */
    public function recalcDerived(NilaiSumatif $row, ?TeacherAdminBook $book = null): NilaiSumatif
    {
        $book = $book ?? $row->adminBook;

        if (! $book) {
            return $row;
        }

        $columns = $this->columnsFor($book);
        $values = $this->valuesFor($row, $columns);

        // Jaga konsistensi bila komponen STS/SAS berubah di luar jalur upsert.
        $komponen = app(SumatifKomponenService::class);
        $komponen->recalcRow($row, $book, 'sts');
        $komponen->recalcRow($row, $book, 'sas');

        $this->applyDerived($row, $book, $values);

        if ($row->isDirty()) {
            $row->save();
        }

        return $row;
    }

    /**
     * Hitung ulang seluruh siswa dalam satu buku.
     */
    public function recalcByBook(TeacherAdminBook $book, bool $pakaiRsTersimpan = false): int
    {
        $columns = $this->columnsFor($book);
        $updated = 0;

        $divisor = $this->rsDivisor($book);

        NilaiSumatif::where('admin_book_id', $book->id)->each(function (NilaiSumatif $row) use ($book, $columns, $divisor, $pakaiRsTersimpan, &$updated) {
            $values = $this->valuesFor($row, $columns);

            if ($pakaiRsTersimpan) {
                $values['__pakai_tersimpan'] = true;
            }

            $this->applyDerived($row, $book, $values, $divisor);

            if ($row->isDirty()) {
                $row->save();
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Buang nilai kolom yang dihapus dari JSON semua siswa (tanpa menyentuh legacy).
     *
     * @param  array<int, string>  $removedIds
     */
    protected function pruneExtraValues(string $bookId, array $removedIds): void
    {
        $extraRemoved = array_values(array_diff($removedIds, self::LEGACY_IDS));

        if (empty($extraRemoved)) {
            return;
        }

        NilaiSumatif::where('admin_book_id', $bookId)->each(function (NilaiSumatif $row) use ($extraRemoved) {
            $extra = $row->sumatif_harian;
            if (! is_array($extra) || empty($extra)) {
                return;
            }

            $changed = false;
            foreach ($extraRemoved as $id) {
                if (array_key_exists($id, $extra)) {
                    unset($extra[$id]);
                    $changed = true;
                }
            }

            if ($changed) {
                $row->sumatif_harian = ! empty($extra) ? $extra : null;
                $row->saveQuietly();
            }
        });
    }

    /**
     * Terapkan rumus turunan yang sama untuk semua jalur:
     *  RS = rata-rata SH terisi
     *  RSA = (STS + SAS) / 2
     *  NR Murni = (RS + RSA) / 2 — selalu otomatis
     *  Raport STS = (NR Murni + STS) / 2 — selalu otomatis
     *  NR Final = (NR Murni×wRs + STS×wSts + SAS×wSas) / 100 — kecuali
     *             diisi manual (nr_final_manual)
     *
     * @param  array<string, float|null>  $values
     */
    protected function applyDerived(NilaiSumatif $row, TeacherAdminBook $book, array $values, ?int $divisor = null): void
    {
        $wRs = (float) ($book->nr_final_weight_rs ?? 50.0);
        $wSts = (float) ($book->nr_final_weight_sts ?? 25.0);
        $wSas = (float) ($book->nr_final_weight_sas ?? 25.0);

        $rs = $this->calcRs(
            $values,
            $divisor ?? $this->rsDivisor($book, $values, (string) $row->student_id)
        );

        // Pemanggil yang hanya ingin menghitung ulang turunan (mis. setelah
        // aturan RSA berubah) boleh menyerahkan nilai tersimpan. Tanpa ini,
        // baris yang kolom SH-nya sudah tidak dikirim akan kehilangan RS.
        if (($values['__pakai_tersimpan'] ?? false) === true) {
            $rs = $row->rs !== null ? (float) $row->rs : null;
        }

        $sts = $row->sts !== null ? (float) $row->sts : null;
        $sas = $row->sas !== null ? (float) $row->sas : null;

        $row->rs = $rs;

        // RSA selalu otomatis (rata-rata STS & SAS).
        $row->rsa_manual = false;
        $row->rsa = NilaiSumatif::calcRsa($sts, $sas);

        // NR Murni selalu otomatis (rata-rata RS & RSA) — tidak bisa dikoreksi.
        // RS yang dipakai adalah RS yang sudah dibulatkan sesuai aturan sekolah.
        $row->nr_murni_manual = false;
        $row->nr_murni = NilaiSumatif::calcNrMurni(
            $rs,
            $row->rsa !== null ? (float) $row->rsa : null,
            \App\Support\NilaiRounding::forSchool($book->school_id),
        );

        // Raport STS selalu otomatis dari NR Murni & STS.
        $row->raport_sts = NilaiSumatif::calcRaportSts(
            $row->nr_murni !== null ? (float) $row->nr_murni : null,
            $sts,
        );

        // NR Final dihitung dari NR Murni; guru masih boleh mengoreksinya.
        // Isian manual guru dipakai apa adanya, baik lebih besar maupun lebih
        // kecil dari NR Murni. Lantai NR Murni untuk angka otomatis
        // dinonaktifkan lewat NilaiSumatif::NR_FINAL_MIN_NR_MURNI.
        if (! $row->nr_final_manual) {
            // Aturan pembulatan sekolah diterapkan saat menyimpan, bukan hanya
            // saat menampilkan: kolom NR Final di tab Mapel leger & buku nilai
            // tidak boleh menyisakan angka desimal (83,25 → 83).
            $row->nr_final = \App\Support\NilaiRounding::round(
                NilaiSumatif::calcNrFinalDariMurni(
                    $row->nr_murni !== null ? (float) $row->nr_murni : null,
                    $rs,
                    $sts,
                    $sas,
                    $wRs,
                    $wSts,
                    $wSas,
                ),
                \App\Support\NilaiRounding::forSchool($book->school_id),
            );
        }
    }

    protected function numericOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    /**
     * Ringkasan nilai SH untuk rekap/API: [columnId => label + value].
     *
     * @param  array<int, array{id:string,label:string,legacy:bool}>  $columns
     * @return array<int, array{id:string,label:string,value:float|null}>
     */
    public function summaryRows(?NilaiSumatif $row, array $columns): array
    {
        $values = $this->valuesFor($row, $columns);

        return array_map(fn ($col) => [
            'id' => $col['id'],
            'label' => $col['label'],
            'value' => $values[$col['id']] ?? null,
        ], $columns);
    }

    /**
     * Helper untuk query builder: ekspresi MySQL JSON untuk mengambil nilai
     * kolom dinamis tertentu (dipakai bila perlu agregasi SQL).
     */
    public function jsonValueExpression(string $columnId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $columnId);

        return "JSON_UNQUOTE(JSON_EXTRACT(sumatif_harian, '$.{$safe}'))";
    }

    /**
     * Statistik jumlah kolom dinamis yang terisi per buku (untuk rekap validasi).
     */
    public function filledColumnCounts(TeacherAdminBook $book): array
    {
        $columns = $this->columnsFor($book);
        $counts = [];

        NilaiSumatif::where('admin_book_id', $book->id)
            ->get()
            ->each(function (NilaiSumatif $row) use ($columns, &$counts) {
                foreach ($this->valuesFor($row, $columns) as $id => $value) {
                    if ($value !== null) {
                        $counts[$id] = ($counts[$id] ?? 0) + 1;
                    }
                }
            });

        return $counts;
    }
}
