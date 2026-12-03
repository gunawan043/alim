<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\GradeLevelSubject;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\SubjectKktp;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Observers\StudyGroupSubjectObserver;

/**
 * Menyelaraskan struktur mapel rombel dengan struktur mapel tingkatnya.
 *
 * Sumber kebenaran: `grade_level_subjects` (mapel per tingkat + TA).
 * Turunan langsung:
 *  - `study_group_subjects` (mapel rombel)
 *  - `teacher_admin_books` (buku nilai per mapel/rombel/TA/semester)
 *
 * Dipakai oleh observer rombel, observer mapel tingkat, dan perintah
 * sinkronisasi periode agar tidak ada lagi rombel yang kosong mapel.
 */
class RombelSubjectProvisioner
{
    /**
     * @return array{assignments:int, books:int, released:int}
     */
    public function provision(StudyGroup $group, bool $createBooks = true): array
    {
        $group->loadMissing(['school', 'gradeLevel']);

        $academicYear = $group->academic_year_id
            ? AcademicYear::find($group->academic_year_id)
            : AcademicYear::where('is_active', true)->first();

        if (! $academicYear || ! $group->grade_level_id) {
            return ['assignments' => 0, 'books' => 0, 'released' => 0];
        }

        // Model ini bisa berasal dari event `updated` yang masih menyimpan
        // atribut lama; baca ulang agar jurusan yang baru dipakai.
        $group = StudyGroup::query()->with(['school'])->find($group->id) ?? $group;

        $rows = GradeLevelSubject::query()
            ->forAcademicYear($academicYear->id)
            ->orderByAcademicYearFirst()
            ->where('grade_level_id', $group->grade_level_id)
            ->where('is_active', true)
            ->get()
            // Mapel bertanda jurusan hanya untuk rombel dengan jurusan itu;
            // baris tanpa jurusan berlaku untuk semua rombel tingkat.
            ->filter(fn (GradeLevelSubject $row) => $this->appliesTo($row, $group))
            ->values()
            ->unique('subject_id');

        if ($rows->isEmpty()) {
            return ['assignments' => 0, 'books' => 0, 'released' => 0];
        }

        $assignments = 0;
        $books = 0;

        // Bulk provisioning tidak perlu memicu job per baris; buku nilai
        // dibuat langsung oleh service ini.
        StudyGroupSubjectObserver::disable();

        try {
            foreach ($rows as $row) {
                $subject = StudyGroupSubject::withTrashed()->firstOrNew([
                    'study_group_id' => $group->id,
                    'subject_id' => $row->subject_id,
                    'academic_year_id' => $academicYear->id,
                ]);

                $wasRecentlyCreated = ! $subject->exists;

                if ($subject->trashed()) {
                    $subject->restore();
                }

                // JP rombel mengikuti Peta untuk jurusannya. Tanpa ini jadwal
                // rombel menyimpan angka lama (mis. 2 JP) sementara Peta
                // jurusan sudah 3 JP, dan SK membaca angka jadwal itu.
                $subject->fill([
                    'school_id' => $group->school_id,
                    'weekly_hours' => $this->hoursFromRow($subject, $row),
                    'is_active' => true,
                ])->save();

                if ($wasRecentlyCreated) {
                    $assignments++;
                }

                if (! $createBooks) {
                    continue;
                }

                // Buku nilai hanya untuk guru yang benar-benar ditugaskan
                // mengajar mapel ini di rombel ini (lewat SK). Mapel tanpa
                // guru dibiarkan tanpa buku — dulu dijatuhkan ke wali kelas
                // atau kepala sekolah sebagai "pengganti", akibatnya guru
                // melihat mapel yang tidak ada di SK-nya.
                $teacherId = $subject->teacher_id
                    ?: TeachingAssignment::query()
                        ->where('school_id', $group->school_id)
                        ->where('study_group_id', $group->id)
                        ->where('subject_id', $row->subject_id)
                        ->where('academic_year_id', $academicYear->id)
                        ->where('status', 'active')
                        ->value('teacher_id');

                if (! $teacherId) {
                    continue;
                }

                $existingBook = TeacherAdminBook::query()
                    ->where('subject_id', $row->subject_id)
                    ->where('study_group_id', $group->id)
                    ->where('academic_year_id', $academicYear->id)
                    ->where('semester', $academicYear->semester)
                    ->first();

                if ($existingBook) {
                    $changes = [];

                    if (! $existingBook->teacher_id) {
                        $changes['teacher_id'] = $teacherId;
                    }
                    if ((string) $existingBook->school_id !== (string) $group->school_id) {
                        $changes['school_id'] = $group->school_id;
                    }
                    if (! $existingBook->is_active) {
                        $changes['is_active'] = true;
                    }

                    if ($changes !== []) {
                        $existingBook->forceFill($changes)->save();
                    }

                    continue;
                }

                $kktpId = SubjectKktp::query()
                    ->where('school_id', $group->school_id)
                    ->where('subject_id', $row->subject_id)
                    ->where('grade_level_id', $group->grade_level_id)
                    ->where('academic_year_id', $academicYear->id)
                    ->where('semester', $academicYear->semester)
                    ->value('id');

                TeacherAdminBook::create([
                    'teacher_id' => $teacherId,
                    'subject_id' => $row->subject_id,
                    'study_group_id' => $group->id,
                    'school_id' => $group->school_id,
                    'academic_year_id' => $academicYear->id,
                    'semester' => $academicYear->semester,
                    'kktp_id' => $kktpId,
                    'is_active' => true,
                ]);

                $books++;
            }
        } finally {
            StudyGroupSubjectObserver::enable();
        }

        // Mapel yang tidak lagi menjadi bagian rombel ini (mis. rombel
        // berganti jurusan) dilepas dari jadwal. Buku nilainya TIDAK
        // disembunyikan: nilai yang sudah diisi guru harus tetap dapat dibuka
        // pemiliknya (dan dilihat pimpinan) walau mapel keluar dari Peta.
        $subjectIds = $rows->pluck('subject_id')->all();

        $dilepas = StudyGroupSubject::query()
            ->where('study_group_id', $group->id)
            ->where('academic_year_id', $academicYear->id)
            ->where('is_active', true)
            ->whereNotIn('subject_id', $subjectIds)
            ->update(['is_active' => false]);

        if ($dilepas > 0) {
            // Tandai buku sebagai "lepas kurikulum" tanpa menghilangkannya.
            // is_active=false TIDAK lagi dipakai untuk menyembunyikan buku.
            TeacherAdminBook::query()
                ->where('study_group_id', $group->id)
                ->where('academic_year_id', $academicYear->id)
                ->whereNotIn('subject_id', $subjectIds)
                ->update(['is_active' => false]);
        }

        return ['assignments' => $assignments, 'books' => $books, 'released' => (int) $dilepas];
    }

    /**
     * Mapel tanpa jurusan (track kosong) berlaku untuk semua rombel.
     */
    public static function isTrackUmum(?string $track): bool
    {
        return strtolower(trim((string) $track)) === '';
    }

    /**
     * Batasi query rombel pada jurusan tertentu. Mapel tanpa jurusan tidak
     * membatasi apa pun.
     */
    public function trackScope(string $track): \Closure
    {
        $track = strtolower(trim($track));

        return function ($query) use ($track) {
            if (self::isTrackUmum($track)) {
                return;
            }

            $query->whereRaw("LOWER(TRIM(COALESCE(peminatan, ''))) = ?", [$track]);
        };
    }

    /**
     * Apakah satu baris mapel tingkat berlaku untuk rombel tertentu.
     *
     * `track` kosong = mapel umum, diterima semua rombel. Selain itu hanya
     * rombel dengan jurusan yang sama.
     *
     * Rombel tanpa jurusan (mis. tingkat yang tidak mengenal penjurusan, atau
     * Kelas 11/12 yang belum diatur jurusannya) menerima seluruh mapel
     * tingkat — sesuai aturan pengaturan rombel.
     */
    public function appliesTo(GradeLevelSubject $row, StudyGroup $group): bool
    {
        if (self::isTrackUmum($row->track)) {
            return true;
        }

        $peminatan = strtolower(trim((string) $group->peminatan));

        if ($peminatan === '') {
            return true;
        }

        return $peminatan === strtolower(trim((string) $row->track));
    }

    /**
     * JP yang disimpan ke jadwal rombel untuk satu baris Peta.
     *
     * JP yang sudah diatur (berbeda dari bawaan lama) adalah penyesuaian
     * jadwal yang disengaja, dan dipertahankan. Selain itu angka mengikuti
     * Peta baris tersebut — termasuk perubahan 2 JP → 3 JP pada Peta jurusan.
     *
     * @param  array<int, int>  $bawaan  JP bawaan lama sistem (2 JP)
     */
    private function hoursFromRow(StudyGroupSubject $subject, GradeLevelSubject $row, array $bawaan = [2]): float
    {
        $peta = (float) ($row->allocation_hours ?: 2);

        if (! $subject->exists) {
            return $peta;
        }

        $tersimpan = (float) $subject->weekly_hours;

        if ($tersimpan > 0 && ! in_array((int) $tersimpan, $bawaan, true) && (int) $tersimpan !== (int) $peta) {
            return $tersimpan;
        }

        return $peta;
    }

    /**
     * Sebarkan satu baris mapel tingkat ke seluruh rombel aktif pada
     * tingkat dan tahun ajaran yang sama, lalu samakan JP jadwal rombel
     * dengan baris Peta itu (hanya untuk rombel yang menerimanya).
     */
    public function provisionGradeLevelRow(GradeLevelSubject $row): int
    {
        $academicYearId = $row->academic_year_id
            ?: AcademicYear::where('is_active', true)->value('id');

        $groups = StudyGroup::query()
            ->with(['school'])
            ->where('grade_level_id', $row->grade_level_id)
            ->where('is_active', true)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get();

        foreach ($groups as $group) {
            $this->provision($group);
        }

        $this->sebarJam($row, $groups);

        return $groups->count();
    }

    /**
     * Samakan JP jadwal rombel dengan baris Peta, hanya pada rombel jurusan
     * baris itu. Tanpa ini, mengubah JP di Peta tidak pernah sampai ke
     * jadwal rombel sehingga SK tetap menampilkan angka lama.
     *
     * @param  \Illuminate\Support\Collection<int, StudyGroup>  $groups
     * @return int jumlah baris jadwal yang ikut berubah
     */
    public function sebarJam(GradeLevelSubject $row, $groups = null): int
    {
        $academicYearId = $row->academic_year_id
            ?: AcademicYear::where('is_active', true)->value('id');

        $groups ??= StudyGroup::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('is_active', true)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get();

        $diubah = 0;

        foreach ($groups as $group) {
            if (! $this->appliesTo($row, $group)) {
                continue;
            }

            $subject = StudyGroupSubject::withTrashed()->firstOrNew([
                'study_group_id' => $group->id,
                'subject_id' => $row->subject_id,
                'academic_year_id' => $academicYearId,
            ]);

            if ($subject->trashed()) {
                $subject->restore();
            }

            $hours = $this->hoursFromRow($subject, $row);

            if (! $subject->is_active || (float) $subject->weekly_hours !== $hours) {
                $subject->fill([
                    'school_id' => $group->school_id,
                    'weekly_hours' => $hours,
                    'is_active' => true,
                ])->save();

                $diubah++;
            }
        }

        return $diubah;
    }
}
