<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\RaporSubject;
use App\Models\Subject;
use App\Models\TeacherAdminBook;
use App\Services\Academic\RombelSubjectProvisioner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu sumber aturan "mapel mana yang masuk rapor, dan dengan urutan apa".
 *
 * Aturan (disetujui): urutan, daftar mapel, dan KKTP ditetapkan SATU KALI per
 * TINGKAT di Peta Kurikulum. Rapor tidak boleh berbeda antar rombel pada
 * tingkat yang sama. Urutan cetak PERSIS mengikuti nomor urut yang diatur di
 * Peta Kurikulum — asal mapel (Pondok/Dinas) tidak lagi menggeser urutan.
 */
class RaporSubjectOrderService
{
    /**
     * Saring mapel sesuai jurusan rombel (Kelas 11 & 12).
     *
     * Aturannya sama persis dengan yang dipakai saat mapel disebar ke rombel
     * (RombelSubjectProvisioner::appliesTo), supaya rapor mencetak mapel yang
     * benar-benar diterima rombel itu:
     *  - mapel tanpa jurusan (umum) selalu ikut;
     *  - mapel bertanda jurusan hanya ikut bila jurusannya sama dengan
     *    jurusan rombel;
     *  - rombel tanpa jurusan menerima semua mapel (belum dijuruskan).
     *
     * @param  Collection<int, Subject>  $subjects
     * @return Collection<int, Subject>
     */
    public function filterByTrack(
        Collection $subjects,
        ?string $gradeLevelId,
        ?string $academicYearId,
        ?string $peminatan,
    ): Collection {
        if ($subjects->isEmpty() || ! $gradeLevelId) {
            return $subjects;
        }

        $peminatan = strtolower(trim((string) $peminatan));

        if ($peminatan === '') {
            return $subjects;
        }

        $meta = $this->structureMeta($gradeLevelId, $academicYearId, $subjects->pluck('id')->all());

        return $subjects
            ->filter(function (Subject $subject) use ($meta, $peminatan) {
                $track = strtolower(trim((string) $meta->get($subject->id)?->track));

                if ($track === '' || RombelSubjectProvisioner::isTrackUmum($track)) {
                    return true;
                }

                return $track === $peminatan;
            })
            ->values();
    }

    /**
     * Urutkan mapel untuk rapor satu tingkat.
     *
     * @param  Collection<int, Subject>  $subjects
     * @return Collection<int, Subject>
     */
    public function sortSubjects(Collection $subjects, ?string $gradeLevelId, ?string $academicYearId, ?string $peminatan = null): Collection
    {
        if ($subjects->isEmpty()) {
            return $subjects;
        }

        $meta = $this->structureMeta($gradeLevelId, $academicYearId, $subjects->pluck('id')->all(), $peminatan);

        // Mapel yang tidak punya baris di Peta tidak punya nomor urut dan tidak
        // bisa diatur; ia bukan bagian susunan rapor tingkat ini.
        return $subjects
            ->filter(fn (Subject $subject) => $meta->has($subject->id))
            ->sortBy(fn (Subject $subject) => $this->sortKey($subject, $meta->get($subject->id)))
            ->values();
    }

    /**
     * ID mapel yang dicetak di rapor untuk satu tingkat pada TA + semester.
     *
     * Null berarti belum pernah diatur — pemanggil memakai seluruh mapel yang
     * tersedia. Array kosong berarti semua mapel sengaja dikeluarkan.
     *
     * @return array<int, string>|null
     */
    public function reportSubjectIds(
        ?string $schoolId,
        ?string $academicYearId,
        ?string $semester,
        ?string $gradeLevelId,
        ?string $studyGroupId = null,
    ): ?array {
        if (! $academicYearId || ! $semester || ! $gradeLevelId) {
            return null;
        }

        // Bila rombel punya daftar sendiri (Kelas 11 & 12 dengan penjurusan),
        // pakai itu; selainnya berlaku pengaturan tingkat.
        $useGroup = $studyGroupId && $this->perStudyGroup($gradeLevelId);

        $rows = $useGroup
            ? RaporSubject::query()
                ->forScope($schoolId, $academicYearId, $semester, $gradeLevelId)
                ->where('study_group_id', $studyGroupId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['subject_id', 'sort_order'])
            : collect();

        if ($rows->isEmpty()) {
            $rows = RaporSubject::query()
                ->forScope($schoolId, $academicYearId, $semester, $gradeLevelId)
                ->whereNull('study_group_id')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['subject_id', 'sort_order']);
        }

        if ($rows->isEmpty()) {
            return null;
        }

        return $rows->pluck('subject_id')->all();
    }

    /**
     * Apakah daftar mapel rapor tingkat ini disimpan per rombel.
     */
    public function perStudyGroup(?string $gradeLevelId): bool
    {
        if (! $gradeLevelId) {
            return false;
        }

        $level = GradeLevel::query()->whereKey($gradeLevelId)->value('level');

        return $level !== null && (new GradeLevel(['level' => $level]))->raporSubjectsPerStudyGroup();
    }

    /**
     * Simpan daftar mapel rapor satu tingkat pada TA + semester.
     *
     * @param  array<int, string>  $subjectIds
     */
    public function saveReportSubjects(
        ?string $schoolId,
        ?string $academicYearId,
        ?string $semester,
        ?string $gradeLevelId,
        array $subjectIds,
        ?string $studyGroupId = null,
    ): void {
        if (! $schoolId || ! $academicYearId || ! $semester || ! $gradeLevelId) {
            return;
        }

        $keep = array_values(array_unique(array_filter($subjectIds)));
        $now = now();

        // Hanya Kelas 11 & 12 yang menyimpan daftar per rombel. Tingkat lain
        // tetap satu daftar untuk seluruh rombel di tingkat itu.
        $studyGroupId = $studyGroupId && $this->perStudyGroup($gradeLevelId) ? $studyGroupId : null;

        $scope = fn () => RaporSubject::query()
            ->forScope($schoolId, $academicYearId, $semester, $gradeLevelId)
            ->when($studyGroupId, fn ($q) => $q->where('study_group_id', $studyGroupId), fn ($q) => $q->whereNull('study_group_id'));

        // Baris lama dihapus lebih dulu: baris tanpa mapel ini yang tidak ikut
        // dipilih, sekaligus mencegah unik (tingkat/rombel, mapel) bentrok.
        $scope()->when($keep !== [], fn ($q) => $q->whereNotIn('subject_id', $keep))->delete();

        $existing = $keep === []
            ? collect()
            : $scope()->get(['id', 'subject_id', 'sort_order'])->keyBy('subject_id');

        $insert = [];
        foreach ($keep as $index => $subjectId) {
            // Baris yang sudah ada tetap dipakai, tetapi nomor urutnya
            // diperbarui agar perubahan urutan dari halaman Rapor langsung
            // tercermin saat daftar dibaca kembali.
            if ($existing->has($subjectId)) {
                $row = $existing->get($subjectId);
                if ((int) $row->sort_order !== $index + 1) {
                    DB::table('rapor_subjects')
                        ->where('id', $row->id)
                        ->update(['sort_order' => $index + 1, 'updated_at' => $now]);
                }

                continue;
            }

            $insert[] = [
                'id' => (string) Str::uuid(),
                'school_id' => $schoolId,
                'academic_year_id' => $academicYearId,
                'grade_level_id' => $gradeLevelId,
                'study_group_id' => $studyGroupId,
                'semester' => $semester,
                'subject_id' => $subjectId,
                'sort_order' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($insert !== []) {
            DB::table('rapor_subjects')->insert($insert);
        }
    }

    /**
     * Simpan urutan cetak rapor satu tingkat.
     *
     * Mapel pada $orderedSubjectIds ditempatkan lebih dulu sesuai urutan array,
     * lalu mapel lain di tingkat itu mengikuti urutan lamanya. Nomor urut
     * ditulis rapat 1..n pada baris Peta Kurikulum (semua jurusan untuk mapel
     * yang sama), sehingga halaman Rapor dan Peta Kurikulum tetap sinkron.
     *
     * @param  array<int, string>  $orderedSubjectIds
     */
    public function saveOrderGradeLevel(string $gradeLevelId, ?string $academicYearId, array $orderedSubjectIds): int
    {
        $ordered = array_values(array_unique(array_filter(array_map(
            fn ($id) => (string) $id,
            $orderedSubjectIds
        ))));

        if ($ordered === [] || $gradeLevelId === '') {
            return 0;
        }

        $structures = GradeLevelSubject::query()
            ->where('grade_level_id', $gradeLevelId)
            ->when($academicYearId, fn ($q) => $q->forAcademicYear($academicYearId))
            ->orderByAcademicYearFirst()
            ->get();

        // Nomor urut yang sedang dipakai tiap mapel (nilai terkecil bila ada
        // beberapa baris jurusan/TA).
        $currentOrder = $structures
            ->groupBy('subject_id')
            ->map(fn ($rows) => (int) ($rows->min(fn ($row) => $row->sort_order ?? 999999)))
            ->all();

        $allSubjectIds = array_keys($currentOrder);
        $ordered = array_values(array_intersect($ordered, $allSubjectIds));

        if ($ordered === []) {
            return 0;
        }

        // Mapel yang tidak dikirim dari halaman Rapor tetap dipertahankan,
        // diletakkan setelah mapel yang diurutkan memakai urutan lamanya.
        $remaining = array_values(array_diff($allSubjectIds, $ordered));
        usort($remaining, function ($a, $b) use ($currentOrder) {
            return [$currentOrder[$a] ?? 999999, (string) $a] <=> [$currentOrder[$b] ?? 999999, (string) $b];
        });

        $final = array_merge($ordered, $remaining);
        $now = now();
        $changed = 0;

        foreach ($final as $index => $subjectId) {
            $changed += GradeLevelSubject::query()
                ->where('grade_level_id', $gradeLevelId)
                ->where('subject_id', $subjectId)
                ->when($academicYearId, fn ($q) => $q->forAcademicYear($academicYearId))
                ->update(['sort_order' => $index + 1, 'updated_at' => $now]);
        }

        return $changed;
    }

    /**
     * Bobot rapor SAS per mapel untuk satu tingkat.
     *
     * Bobot adalah properti TINGKAT: leger, buku nilai, dan rapor membaca angka
     * yang sama untuk semua rombel. Belum diatur → JP ÷ 2 (JP 1 tetap 1).
     *
     * @return array<string, float> [subject_id => bobot efektif]
     */
    public function bobotForGradeLevel(?string $gradeLevelId, ?string $academicYearId, array $subjectIds): array
    {
        if (! $gradeLevelId || $subjectIds === []) {
            return [];
        }

        return $this->structureMeta($gradeLevelId, $academicYearId, $subjectIds)
            ->map(fn (GradeLevelSubject $meta) => $meta->effectiveBobot())
            ->all();
    }

    /**
     * Simpan bobot rapor SAS satu tingkat. Kosong = kembali ke JP ÷ 2.
     *
     * @param  array<string, mixed>  $values  [subject_id => bobot]
     */
    public function saveBobotGradeLevel(string $gradeLevelId, ?string $academicYearId, array $values): int
    {
        $structures = $this->structureMeta($gradeLevelId, $academicYearId, array_keys($values));
        $diubah = 0;

        foreach ($values as $subjectId => $raw) {
            $structure = $structures->get($subjectId);

            if (! $structure) {
                continue;
            }

            $raw = is_string($raw) ? str_replace(',', '.', trim($raw)) : $raw;
            $bobot = ($raw === null || $raw === '' || ! is_numeric($raw))
                ? null
                : round(max(0, (float) $raw), 2);

            $structure->bobot = $bobot;
            $structure->save();
            $diubah++;
        }

        return $diubah;
    }

    /**
     * Metadata urutan + status pondok/dinas per mapel pada satu tingkat.
     *
     * Baris versi TA terpilih diprioritaskan; baris tanpa TA (lama) menjadi
     * cadangan sehingga data lama tetap terbaca. Bila rombel berjurusan dan
     * mapel punya baris khusus jurusan itu, baris tersebut yang dipakai.
     *
     * @param  array<int, string>  $subjectIds
     * @return Collection<string, GradeLevelSubject>
     */
    public function structureMeta(?string $gradeLevelId, ?string $academicYearId, array $subjectIds, ?string $peminatan = null): Collection
    {
        if (! $gradeLevelId || $subjectIds === []) {
            return collect();
        }

        $peminatan = strtolower(trim((string) $peminatan));

        return GradeLevelSubject::query()
            ->where('grade_level_id', $gradeLevelId)
            ->whereIn('subject_id', $subjectIds)
            ->when($academicYearId, fn ($q) => $q->forAcademicYear($academicYearId))
            ->orderByAcademicYearFirst()
            ->get()
            ->sortBy(fn (GradeLevelSubject $meta) => sprintf(
                // Kunci STRING, bukan array: perbandingan array berhenti di
                // jumlah elemen sehingga prioritas jurusan tidak berlaku.
                // 0 = baris jurusan rombel ini, 1 = mapel umum, 2 = jurusan lain.
                '%d|%06d',
                RombelSubjectProvisioner::isTrackUmum($meta->track)
                    ? 1
                    : (strtolower(trim((string) $meta->track)) === $peminatan ? 0 : 2),
                (int) $meta->sort_order,
            ))
            ->unique('subject_id')
            ->keyBy('subject_id');
    }

    /**
     * Kunci pengurutan: nomor urut Peta Kurikulum, lalu nama mapel sebagai
     * penstabil. Asal Pondok/Dinas sengaja tidak ikut: nomor urut yang diatur
     * user harus jadi urutan cetak sebenarnya.
     */
    public function sortKey(Subject $subject, ?GradeLevelSubject $meta): string
    {
        // Kunci berupa STRING, bukan array: perbandingan array pada uasort
        // membandingkan jumlah elemen lebih dulu dan berhenti di elemen yang
        // belum tentu sama panjang, sehingga urutan bisa salah.
        return sprintf(
            '%06d|%s',
            $meta?->sort_order ?? 999999,
            mb_strtolower((string) $subject->name),
        );
    }

    /**
     * Mapel yang aktif di rombel tingkat ini tetapi belum punya baris di Peta
     * Kurikulum, sehingga tidak tercetak di rapor dan tidak bisa diatur
     * urutannya. Dipakai halaman Peta untuk memberi peringatan.
     *
     * @return Collection<int, Subject>
     */
    public function subjectsMissingFromPeta(?string $gradeLevelId, ?string $academicYearId, ?string $semester = null): Collection
    {
        if (! $gradeLevelId) {
            return collect();
        }

        $booked = GradeLevelSubject::query()
            ->where('grade_level_id', $gradeLevelId)
            ->when($academicYearId, fn ($q) => $q->forAcademicYear($academicYearId))
            ->orderByAcademicYearFirst()
            ->pluck('subject_id')
            ->unique()
            ->all();

        $activeBooked = TeacherAdminBook::query()
            ->where('is_active', true)
            ->whereHas('studyGroup', fn ($g) => $g->where('grade_level_id', $gradeLevelId))
            ->when($academicYearId, fn ($b) => $b->where('academic_year_id', $academicYearId))
            ->when($semester, fn ($b) => $b->where('semester', $semester))
            ->distinct()
            ->pluck('subject_id')
            ->all();

        $orphans = array_values(array_diff($activeBooked, $booked));

        if ($orphans === []) {
            return collect();
        }

        return Subject::query()
            ->whereIn('id', $orphans)
            ->orderBy('name')
            ->get();
    }
}
