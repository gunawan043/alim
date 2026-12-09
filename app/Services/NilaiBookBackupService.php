<?php

namespace App\Services;

use App\Models\NilaiBookBackup;
use App\Models\NilaiFormatif;
use App\Models\NilaiSumatif;
use App\Models\TahfidzGradebook;
use App\Models\TahfidzGradebookScore;
use App\Models\TeacherAdminBook;
use App\Support\TransaksiKunci;
use Illuminate\Support\Collection;

/**
 * Cadangan isi satu buku nilai guru.
 *
 * Nilai bisa lenyap tanpa satu baris aplikasi yang memanggil delete():
 * FK cascade menghapus buku beserta seluruh nilainya, dan penghapusan kolom
 * dinamis (Sumatif Harian / komponen STS-SAS) membuang nilai semua siswa.
 * Setiap simpan yang mengubah isi buku mencatat keadaan SEBELUM dan SESUDAH
 * perubahan, sehingga isi buku dapat dikembalikan persis seperti saat
 * cadangan dibuat.
 *
 * Pola mengikuti InstitutionDecreeBackupService (storeIfChanged, fase urutan,
 * prune) agar halaman SK dan halaman nilai bekerja dengan cara yang sama.
 */
class NilaiBookBackupService
{
    /** Batas jumlah cadangan per buku; yang paling lama dibuang. */
    public const MAX_PER_BOOK = 60;

    /** Kolom konfigurasi buku yang ikut dicadangkan (tanpa status alur kerja). */
    private const CONFIG_FIELDS = [
        'nr_final_weight_rs',
        'nr_final_weight_sts',
        'nr_final_weight_sas',
        'sumatif_columns',
        'sts_columns',
        'sas_columns',
        'formatif_columns',
        'guardian_visible_columns',
        'kktp_id',
        'auto_publish',
    ];

    private const SUMATIF_FIELDS = [
        's1', 's2', 's3', 's4', 's5', 's6',
        'sumatif_harian', 'rs',
        'sts', 'sts_components', 'sts_murni', 'raport_sts',
        'sas', 'sas_components', 'sas_murni',
        'rsa', 'rsa_manual', 'nr_murni', 'nr_murni_manual', 'nr_final', 'nr_final_manual',
        'ket', 'paket_soal_id',
    ];

    private const FORMATIF_FIELDS = [
        'skor_lkpd', 'skor_diskusi', 'skor_kuis', 'skor_antarteman',
        'lkpd_scores', 'diskusi_scores', 'kuis_scores', 'antarteman_scores',
        'nr_final', 'nr_final_manual', 'ket',
    ];

    private const TAHFIDZ_SCORE_FIELDS = [
        'npt', 'ziyadah', 'rabt', 'tikrar', 'sts', 'sas',
        'nr_final', 'nr_final_manual', 'ket', 'rapor_sts', 'rapor_sas',
        'total_hafalan', 'kkm', 'status_lulus',
    ];

    /** Kolom buku halaqah (bobot + materi ujian) yang menentukan angka rapor. */
    private const TAHFIDZ_BOOK_FIELDS = [
        'weight_npt', 'weight_ziyadah', 'weight_rabt', 'weight_tikrar', 'weight_sts', 'weight_sas',
        'sts_material', 'sts_surah_start', 'sts_ayah_start', 'sts_surah_end', 'sts_ayah_end',
        'sts_juz', 'sts_page_start', 'sts_line_start', 'sts_page_end', 'sts_line_end',
        'sas_material', 'sas_surah_start', 'sas_ayah_start', 'sas_surah_end', 'sas_ayah_end',
        'sas_juz', 'sas_page_start', 'sas_line_start', 'sas_page_end', 'sas_line_end',
    ];

    /**
     * Susun isi buku sekarang dalam bentuk payload cadangan.
     *
     * @return array{version:int, config:array, sumatif:array, formatif:array, tahfidz:?array}
     */
    public function exportPayload(TeacherAdminBook $book): array
    {
        $config = [];
        foreach (self::CONFIG_FIELDS as $field) {
            $config[$field] = $book->{$field};
        }

        $sumatif = NilaiSumatif::query()
            ->where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->orderBy('student_id')
            ->get()
            ->map(fn (NilaiSumatif $row) => $this->row($row, self::SUMATIF_FIELDS))
            ->values()
            ->all();

        $formatif = NilaiFormatif::query()
            ->where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->orderBy('student_id')
            ->get()
            ->map(fn (NilaiFormatif $row) => $this->row($row, self::FORMATIF_FIELDS))
            ->values()
            ->all();

        return [
            'version' => 1,
            'config' => $config,
            'sumatif' => $sumatif,
            'formatif' => $formatif,
            'tahfidz' => $this->exportTahfidz($book),
        ];
    }

    /**
     * Ringkasan jumlah baris pada payload.
     *
     * @return array{students: int, sumatif: int, formatif: int, tahfidz: int}
     */
    public function summarize(array $payload): array
    {
        $sumatif = $payload['sumatif'] ?? [];
        $formatif = $payload['formatif'] ?? [];
        $tahfidz = $payload['tahfidz']['scores'] ?? [];

        $students = collect($sumatif)->pluck('student_id')
            ->merge(collect($formatif)->pluck('student_id'))
            ->merge(collect($tahfidz)->pluck('student_id'))
            ->filter()
            ->unique()
            ->count();

        return [
            'students' => $students,
            'sumatif' => count($sumatif),
            'formatif' => count($formatif),
            'tahfidz' => count($tahfidz),
        ];
    }

    public function store(TeacherAdminBook $book, ?array $payload = null, string $source = 'setelah-perubahan'): NilaiBookBackup
    {
        $payload ??= $this->exportPayload($book);
        $summary = $this->summarize($payload);

        $backup = NilaiBookBackup::create([
            'admin_book_id' => $book->id,
            'school_id' => $book->school_id,
            'academic_year_id' => $book->academic_year_id,
            'source' => $source,
            'students' => $summary['students'],
            'sumatif_rows' => $summary['sumatif'],
            'formatif_rows' => $summary['formatif'],
            'tahfidz_rows' => $summary['tahfidz'],
            'context_key' => $book->context_key,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'metadata' => json_encode($this->metadata($book), JSON_UNESCAPED_UNICODE),
            'created_by' => auth()->id(),
        ]);

        $this->prune($book);

        return $backup;
    }

    /**
     * Simpan cadangan hanya bila isinya berbeda dari cadangan terakhir buku
     * ini. Dibandingkan lintas fase: pada simpan berulang, cadangan
     * "sebelum" yang baru menulis keadaan sekarang sama dengan cadangan
     * "setelah" simpanan sebelumnya, jadi tidak ada baris kembar.
     */
    public function storeIfChanged(TeacherAdminBook $book, string $source = 'setelah-perubahan', ?array $payload = null): ?NilaiBookBackup
    {
        $payload ??= $this->exportPayload($book);
        $last = $this->latest($book);

        if ($last && $this->fingerprint($last->payloadArray()) === $this->fingerprint($payload)) {
            return null;
        }

        return $this->store($book, $payload, $source);
    }

    /**
     * Cadangan terakhir pada satu fase. Fase "sesudah" selalu menang atas
     * "sebelum" pada detik yang sama, karena satu simpanan menulis keduanya.
     */
    public function latest(TeacherAdminBook $book, ?string $source = null): ?NilaiBookBackup
    {
        $fase = "CASE source
            WHEN 'setelah-pulihkan' THEN 5
            WHEN 'sebelum-pulihkan' THEN 4
            WHEN 'manual' THEN 3
            WHEN 'setelah-perubahan' THEN 2
            ELSE 1
        END";

        $query = NilaiBookBackup::query()->where('admin_book_id', $book->id);

        if ($source !== null) {
            $query->where('source', $source);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByRaw($fase.' DESC')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Pulihkan isi buku dari cadangan. Isi sebelum pemulihan dicadangkan lebih
     * dulu, sehingga pemulihan pun bisa dibatalkan.
     *
     * @return array{sumatif: int, formatif: int, tahfidz: int}
     */
    public function restore(TeacherAdminBook $book, NilaiBookBackup $backup): array
    {
        $this->pastikanMilikBuku($book, $backup);

        $payload = $backup->payloadArray();

        $this->store($book, null, 'sebelum-pulihkan');

        $result = TransaksiKunci::jalankan(function () use ($book, $payload) {
            $this->restoreConfig($book, $payload['config'] ?? []);

            return [
                'sumatif' => $this->restoreSumatif($book, $payload['sumatif'] ?? []),
                'formatif' => $this->restoreFormatif($book, $payload['formatif'] ?? []),
                'tahfidz' => $this->restoreTahfidz($payload['tahfidz'] ?? null),
            ];
        });

        $this->store($book->fresh(), null, 'setelah-pulihkan');

        return $result;
    }

    /**
     * Pulihkan nilai SEBAGIAN santri dari cadangan.
     *
     * Berbeda dengan restore(): santri yang tidak dipilih tidak disentuh sama
     * sekali — barisnya tidak dihapus, walau tidak ada di cadangan. Santri
     * terpilih yang tidak punya baris di cadangan dikosongkan nilainya (bukan
     * dihapus barisnya) agar artinya sama dengan "saat cadangan dibuat".
     *
     * Pengaturan buku (bobot/kolom) TIDAK diubah: itu milik seluruh buku,
     * bukan milik satu santri.
     *
     * @param  array<int, string>  $studentIds
     * @return array{sumatif: int, formatif: int, tahfidz: int, dikosongkan: int, dilewati: int}
     */
    public function restoreStudents(TeacherAdminBook $book, NilaiBookBackup $backup, array $studentIds): array
    {
        $this->pastikanMilikBuku($book, $backup);

        $dipilih = collect($studentIds)
            ->map(fn ($id) => (string) $id)
            ->filter(fn ($id) => $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($dipilih === []) {
            throw new \InvalidArgumentException('Pilih minimal satu santri untuk dipulihkan.');
        }

        $payload = $backup->payloadArray();

        $sumatifCadangan = $this->barisPerSantri($payload['sumatif'] ?? []);
        $formatifCadangan = $this->barisPerSantri($payload['formatif'] ?? []);
        $tahfidzCadangan = $this->barisPerSantri($payload['tahfidz']['scores'] ?? []);

        // Santri yang dipilih tetapi tidak ada di cadangan mana pun: tidak ada
        // yang bisa dipulihkan, dan mengosongkannya akan membuang data.
        $adaDiCadangan = collect($dipilih)
            ->filter(fn ($id) => isset($sumatifCadangan[$id]) || isset($formatifCadangan[$id]) || isset($tahfidzCadangan[$id]))
            ->values()
            ->all();

        $dilewati = count($dipilih) - count($adaDiCadangan);

        if ($adaDiCadangan === []) {
            throw new \InvalidArgumentException('Santri yang dipilih tidak ada di cadangan ini.');
        }

        $this->store($book, null, 'sebelum-pulihkan');

        $result = TransaksiKunci::jalankan(function () use ($book, $payload, $adaDiCadangan, $sumatifCadangan, $formatifCadangan, $tahfidzCadangan) {
            $sekarangSumatif = $this->idSiswaAda(
                NilaiSumatif::query()->where('admin_book_id', $book->id)->where('semester', $book->semester)->pluck('student_id')->all()
            );
            $sekarangFormatif = $this->idSiswaAda(
                NilaiFormatif::query()->where('admin_book_id', $book->id)->where('semester', $book->semester)->pluck('student_id')->all()
            );

            $dikosongkan = 0;

            foreach ($adaDiCadangan as $studentId) {
                $row = $sumatifCadangan[$studentId] ?? null;

                if ($row !== null) {
                    NilaiSumatif::updateOrCreate(
                        ['admin_book_id' => $book->id, 'student_id' => $studentId, 'semester' => $book->semester],
                        array_merge($this->valuesFrom($row, self::SUMATIF_FIELDS), [
                            'academic_year_id' => $book->academic_year_id,
                        ])
                    );
                } elseif (isset($sekarangSumatif[$studentId])) {
                    // Ada sekarang, kosong di cadangan → kosongkan nilainya,
                    // bukan hapus barisnya.
                    NilaiSumatif::where('admin_book_id', $book->id)
                        ->where('student_id', $studentId)
                        ->where('semester', $book->semester)
                        ->first()
                        ?->forceFill($this->kosongkan(self::SUMATIF_FIELDS))->save();
                    $dikosongkan++;
                }

                $rowFormatif = $formatifCadangan[$studentId] ?? null;

                if ($rowFormatif !== null) {
                    NilaiFormatif::updateOrCreate(
                        ['admin_book_id' => $book->id, 'student_id' => $studentId, 'semester' => $book->semester],
                        array_merge($this->valuesFrom($rowFormatif, self::FORMATIF_FIELDS), [
                            'academic_year_id' => $book->academic_year_id,
                        ])
                    );
                } elseif (isset($sekarangFormatif[$studentId])) {
                    NilaiFormatif::where('admin_book_id', $book->id)
                        ->where('student_id', $studentId)
                        ->where('semester', $book->semester)
                        ->first()
                        ?->forceFill($this->kosongkan(self::FORMATIF_FIELDS))->save();
                    $dikosongkan++;
                }
            }

            $tahfidz = $this->restoreTahfidzSebagian($payload['tahfidz'] ?? null, $adaDiCadangan, $tahfidzCadangan);

            return [
                'sumatif' => count(array_intersect($adaDiCadangan, array_keys($sumatifCadangan))),
                'formatif' => count(array_intersect($adaDiCadangan, array_keys($formatifCadangan))),
                'tahfidz' => $tahfidz,
                'dikosongkan' => $dikosongkan,
            ];
        });

        $result['dilewati'] = $dilewati;

        $this->store($book->fresh(), null, 'setelah-pulihkan');

        return $result;
    }

    private function pastikanMilikBuku(TeacherAdminBook $book, NilaiBookBackup $backup): void
    {
        if ((string) $backup->admin_book_id !== (string) $book->id) {
            throw new \InvalidArgumentException('Cadangan bukan milik buku nilai ini.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function barisPerSantri(array $rows): array
    {
        $hasil = [];

        foreach ($rows as $row) {
            $studentId = (string) ($row['student_id'] ?? '');
            if ($studentId !== '') {
                $hasil[$studentId] = $row;
            }
        }

        return $hasil;
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<string, true>
     */
    private function idSiswaAda(array $ids): array
    {
        $hasil = [];
        foreach ($ids as $id) {
            $hasil[(string) $id] = true;
        }

        return $hasil;
    }

    /**
     * @param  array<int, string>  $fields
     * @return array<string, null>
     */
    private function kosongkan(array $fields): array
    {
        return array_fill_keys($fields, null);
    }

    /**
     * Versi sebagian dari restoreTahfidz(): hanya baris santri terpilih yang
     * ditulis, baris santri lain tidak dihapus.
     *
     * @param  array<int, string>  $studentIds
     * @param  array<string, array<string, mixed>>  $cadangan
     */
    private function restoreTahfidzSebagian(?array $tahfidz, array $studentIds, array $cadangan): int
    {
        if (! $tahfidz) {
            return 0;
        }

        $gradebookId = $tahfidz['gradebook_id'] ?? null;

        if ($gradebookId) {
            $gradebook = TahfidzGradebook::find($gradebookId);
            if (! $gradebook) {
                return 0;
            }

            $query = TahfidzGradebookScore::query()->where('tahfidz_gradebook_id', $gradebook->id);
        } else {
            $studyGroupId = $tahfidz['study_group_id'] ?? null;
            $academicYearId = $tahfidz['academic_year_id'] ?? null;

            if (! $studyGroupId || ! $academicYearId) {
                return 0;
            }

            $query = TahfidzGradebookScore::query()
                ->whereNull('tahfidz_gradebook_id')
                ->where('study_group_id', $studyGroupId)
                ->where('academic_year_id', $academicYearId);
        }

        $extra = array_filter([
            'tahfidz_gradebook_id' => $gradebookId,
            'study_group_id' => $tahfidz['study_group_id'] ?? null,
            'academic_year_id' => $tahfidz['academic_year_id'] ?? null,
        ], fn ($v) => $v !== null);

        $jumlah = 0;

        foreach ($studentIds as $studentId) {
            $row = $cadangan[$studentId] ?? null;
            if ($row === null) {
                continue;
            }

            $existing = (clone $query)->where('student_id', $studentId)->first()
                ?? new TahfidzGradebookScore(['student_id' => $studentId]);

            $existing->forceFill($this->valuesFrom($row, self::TAHFIDZ_SCORE_FIELDS));
            foreach ($extra as $field => $value) {
                $existing->{$field} = $value;
            }
            $existing->save();
            $jumlah++;
        }

        return $jumlah;
    }

    /**
     * Kembalikan konfigurasi yang menentukan arti nilai (bobot, definisi
     * kolom). Tanpa definisi kolom, nilai kolom dinamis di JSON menjadi
     * tak terlihat walau datanya sudah kembali.
     */
    private function restoreConfig(TeacherAdminBook $book, array $config): void
    {
        $attributes = [];

        foreach (self::CONFIG_FIELDS as $field) {
            if (array_key_exists($field, $config)) {
                $attributes[$field] = $config[$field];
            }
        }

        if ($attributes !== []) {
            $book->forceFill($attributes)->saveQuietly();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function restoreSumatif(TeacherAdminBook $book, array $rows): int
    {
        $wanted = [];

        foreach ($rows as $row) {
            $studentId = (string) ($row['student_id'] ?? '');
            if ($studentId === '') {
                continue;
            }
            $wanted[$studentId] = true;

            NilaiSumatif::updateOrCreate(
                [
                    'admin_book_id' => $book->id,
                    'student_id' => $studentId,
                    'semester' => $book->semester,
                ],
                array_merge($this->valuesFrom($row, self::SUMATIF_FIELDS), [
                    'academic_year_id' => $book->academic_year_id,
                ])
            );
        }

        // Pemulihan = restorasi penuh: baris yang tidak ada di cadangan memang
        // tidak ada pada saat cadangan dibuat. Isi sekarang sudah dicadangkan
        // di 'sebelum-pulihkan'.
        NilaiSumatif::query()
            ->where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->get(['id', 'student_id'])
            ->reject(fn ($row) => isset($wanted[(string) $row->student_id]))
            ->each(fn ($row) => $row->delete());

        return count($wanted);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function restoreFormatif(TeacherAdminBook $book, array $rows): int
    {
        $wanted = [];

        foreach ($rows as $row) {
            $studentId = (string) ($row['student_id'] ?? '');
            if ($studentId === '') {
                continue;
            }
            $wanted[$studentId] = true;

            NilaiFormatif::updateOrCreate(
                [
                    'admin_book_id' => $book->id,
                    'student_id' => $studentId,
                    'semester' => $book->semester,
                ],
                array_merge($this->valuesFrom($row, self::FORMATIF_FIELDS), [
                    'academic_year_id' => $book->academic_year_id,
                ])
            );
        }

        NilaiFormatif::query()
            ->where('admin_book_id', $book->id)
            ->where('semester', $book->semester)
            ->get(['id', 'student_id'])
            ->reject(fn ($row) => isset($wanted[(string) $row->student_id]))
            ->each(fn ($row) => $row->delete());

        return count($wanted);
    }

    private function restoreTahfidz(?array $tahfidz): int
    {
        if (! $tahfidz) {
            return 0;
        }

        $gradebookId = $tahfidz['gradebook_id'] ?? null;

        if ($gradebookId) {
            $book = TahfidzGradebook::find($gradebookId);
            if (! $book) {
                return 0;
            }

            $book->forceFill($this->valuesFrom($tahfidz['book'] ?? [], self::TAHFIDZ_BOOK_FIELDS))->saveQuietly();

            $query = TahfidzGradebookScore::query()->where('tahfidz_gradebook_id', $book->id);
        } else {
            $studyGroupId = $tahfidz['study_group_id'] ?? null;
            $academicYearId = $tahfidz['academic_year_id'] ?? null;

            if (! $studyGroupId || ! $academicYearId) {
                return 0;
            }

            $query = TahfidzGradebookScore::query()
                ->whereNull('tahfidz_gradebook_id')
                ->where('study_group_id', $studyGroupId)
                ->where('academic_year_id', $academicYearId);
        }

        $wanted = [];
        $extra = array_filter([
            'tahfidz_gradebook_id' => $gradebookId,
            'study_group_id' => $tahfidz['study_group_id'] ?? null,
            'academic_year_id' => $tahfidz['academic_year_id'] ?? null,
        ], fn ($v) => $v !== null);

        foreach (($tahfidz['scores'] ?? []) as $row) {
            $studentId = (string) ($row['student_id'] ?? '');
            if ($studentId === '') {
                continue;
            }
            $wanted[$studentId] = true;

            $existing = (clone $query)->where('student_id', $studentId)->first()
                ?? new TahfidzGradebookScore(['student_id' => $studentId]);

            $existing->forceFill($this->valuesFrom($row, self::TAHFIDZ_SCORE_FIELDS));
            foreach ($extra as $field => $value) {
                $existing->{$field} = $value;
            }
            if ($gradebookId) {
                $existing->tahfidz_gradebook_id = $gradebookId;
            }
            $existing->save();
        }

        (clone $query)->get(['id', 'student_id'])
            ->reject(fn ($row) => isset($wanted[(string) $row->student_id]))
            ->each(fn ($row) => $row->delete());

        return count($wanted);
    }

    /**
     * Nilai tahfidz tidak disimpan di admin_nilai_*: halaqah memakai
     * tahfidz_gradebooks, rombel tanpa halaqah memakai baris dengan
     * tahfidz_gradebook_id null pada study_group + tahun ajaran yang sama.
     */
    private function exportTahfidz(TeacherAdminBook $book): ?array
    {
        $subject = $book->subject;

        if (! $subject || ! app(TahfidzSubjectResolver::class)->isTahfidz($subject)) {
            return null;
        }

        $gradebook = TahfidzGradebook::query()
            ->where('subject_id', $book->subject_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->where('school_id', $book->school_id)
            ->where('semester', $book->semester)
            ->whereHas('group', fn ($q) => $q->where('school_id', $book->school_id))
            ->orderBy('created_at')
            ->first();

        if ($gradebook) {
            $scores = TahfidzGradebookScore::query()
                ->where('tahfidz_gradebook_id', $gradebook->id)
                ->orderBy('student_id')
                ->get(['student_id', ...self::TAHFIDZ_SCORE_FIELDS])
                ->map(fn ($row) => $row->only(['student_id', ...self::TAHFIDZ_SCORE_FIELDS]))
                ->values()
                ->all();
        } else {
            $scores = TahfidzGradebookScore::query()
                ->whereNull('tahfidz_gradebook_id')
                ->where('study_group_id', $book->study_group_id)
                ->where('academic_year_id', $book->academic_year_id)
                ->orderBy('student_id')
                ->get(['student_id', ...self::TAHFIDZ_SCORE_FIELDS])
                ->map(fn ($row) => $row->only(['student_id', ...self::TAHFIDZ_SCORE_FIELDS]))
                ->values()
                ->all();
        }

        if (! $gradebook && $scores === []) {
            return null;
        }

        return [
            'gradebook_id' => $gradebook?->id,
            'study_group_id' => $gradebook ? null : $book->study_group_id,
            'academic_year_id' => $book->academic_year_id,
            'book' => $gradebook ? $this->row($gradebook, self::TAHFIDZ_BOOK_FIELDS) : [],
            'scores' => $scores,
        ];
    }

    /**
     * @param  array<int, string>  $fields
     * @return array<string, mixed>
     */
    private function row($model, array $fields): array
    {
        $values = ['student_id' => (string) $model->student_id];

        foreach ($fields as $field) {
            $values[$field] = $model->{$field};
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $fields
     * @return array<string, mixed>
     */
    private function valuesFrom(array $row, array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            if (array_key_exists($field, $row)) {
                $values[$field] = $row[$field];
            }
        }

        return $values;
    }

    private function prune(TeacherAdminBook $book): void
    {
        $ids = NilaiBookBackup::where('admin_book_id', $book->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(self::MAX_PER_BOOK)
            ->take(1000)
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            NilaiBookBackup::whereIn('id', $ids)->delete();
        }
    }

    private function metadata(TeacherAdminBook $book): array
    {
        $book->loadMissing(['subject:id,name', 'studyGroup:id,name', 'teacher:id,name']);

        return [
            'subject' => $book->subject?->name,
            'study_group' => $book->studyGroup?->name,
            'teacher' => $book->teacher?->name,
            'semester' => $book->semester,
            'academic_year_id' => $book->academic_year_id,
            'school_id' => $book->school_id,
            'context_key' => $book->context_key,
            'published_at' => optional($book->published_at)->toIso8601String(),
            'locked_at' => optional($book->locked_at)->toIso8601String(),
        ];
    }

    /**
     * Sidik isi cadangan untuk mendeteksi simpan yang tidak mengubah angka.
     */
    private function fingerprint(array $payload): string
    {
        $normalize = function ($value) use (&$normalize) {
            if (! is_array($value)) {
                return $value;
            }

            if (array_is_list($value)) {
                return array_map($normalize, $value);
            }

            ksort($value);

            return array_map($normalize, $value);
        };

        return md5(json_encode([
            $normalize($payload['config'] ?? []),
            $normalize($payload['sumatif'] ?? []),
            $normalize($payload['formatif'] ?? []),
            $normalize($payload['tahfidz'] ?? null),
        ], JSON_UNESCAPED_UNICODE));
    }
}
