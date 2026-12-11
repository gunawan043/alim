<?php

namespace App\Services;

use App\Support\TransaksiKunci;
use App\Support\PenugasanMassal;

use App\Models\AcademicYear;
use App\Models\AdditionalTaskType;
use App\Models\GtkCrossUnitAssignment;
use App\Models\GtkEmployment;
use App\Models\GtkWorkUnit;
use App\Models\InstitutionDecree;
use App\Models\OtherTeacherTask;
use App\Models\OtherTeacherTaskSubject;
use App\Models\School;
use App\Models\StructuralAssignment;
use App\Models\StructuralPosition;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\SubjectKktp;
use App\Models\TeacherAdminBook;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\DecreePositionOrdering;
use App\Services\Documents\SchoolLeaderService;
use App\Services\GuruPendampingHours;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sumber tunggal untuk isi matriks SK Pembagian Tugas:
 *  - menyusun data tampilan (live maupun snapshot),
 *  - menyimpan/menyinkronkan matriks (penugasan, tugas tambahan, buku admin),
 *  - membekukan snapshot saat SK diterbitkan.
 *
 * Dipakai bersama oleh InstitutionDecreeController, TeachingAssignmentController,
 * dan proses import agar hasilnya selalu sama.
 */
class InstitutionDecreeMatrixService
{
    public function __construct(private GuruPendampingHours $pendamping)
    {
    }

    /**
     * Data untuk halaman detail/cetak. Default memakai snapshot agar cetak ulang
     * tidak berubah ketika data master diperbarui.
     */
    public function renderData(InstitutionDecree $decree, bool $preferSnapshot = true): array
    {
        if ($preferSnapshot) {
            $snapshot = $this->decodeSnapshot($decree);
            if ($snapshot !== null) {
                return $this->toViewData($snapshot, true, $decree->matrix_snapshot_at);
            }
        }

        return $this->toViewData($this->buildSnapshot($decree), false, null);
    }

    /**
     * Susun snapshot dari data terkini, lalu simpan ke SK.
     */
    /**
     * Jumlah penugasan (guru × rombel × mapel) yang tercatat di snapshot.
     * Dipakai untuk menilai apakah arsip baru layak menggantikan yang lama.
     */
    private function hitungPasanganSnapshot(array $snapshot): int
    {
        $jumlah = 0;

        foreach (($snapshot['rows'] ?? []) as $row) {
            foreach (($row['subjects'] ?? []) as $subject) {
                foreach (($subject['hours'] ?? []) as $jam) {
                    if ((float) $jam > 0) {
                        $jumlah++;
                    }
                }
            }
        }

        return $jumlah;
    }

    public function refreshSnapshot(InstitutionDecree $decree, ?array $pendingTasks = null): array
    {
        $snapshot = $this->buildSnapshot($decree, $pendingTasks);
        $snapshot['captured_at'] = now()->toIso8601String();

        // Snapshot adalah arsip resmi isi SK dan sumber tampilan halaman
        // detail. Jangan pernah menimpanya dengan arsip yang jauh lebih
        // sedikit penugasannya: pada 2026-12-03 snapshot 441 penugasan
        // tertimpa arsip 2 penugasan sehingga halaman terlihat kosong walau
        // tabel penugasan sudah dipulihkan.
        $pasanganSnapshot = $this->hitungPasanganSnapshot($snapshot);
        $adaPenugasan = TeachingAssignment::where('decree_id', $decree->id)
            ->where('status', 'active')
            ->count();

        $lama = $this->decodeSnapshot($decree);
        $pasanganLama = $lama ? $this->hitungPasanganSnapshot($lama) : 0;

        if ($adaPenugasan > 0 && $pasanganSnapshot < $pasanganLama) {
            Log::warning('Snapshot SK yang lebih sedikit tidak dibekukan', [
                'decree_id' => $decree->id,
                'pasangan_baru' => $pasanganSnapshot,
                'pasangan_lama' => $pasanganLama,
            ]);

            return $lama;
        }

        $decree->forceFill([
            'matrix_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'matrix_snapshot_at' => now(),
        ])->save();

        return $snapshot;
    }

    /**
     * Snapshot yang sudah tersimpan (null bila SK lama/belum pernah dibekukan).
     */
    public function decodeSnapshot(InstitutionDecree $decree): ?array
    {
        $raw = $decree->matrix_snapshot;

        if (blank($raw)) {
            return null;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) && isset($decoded['rows']) ? $decoded : null;
    }

    /**
     * Bangun snapshot matriks dari kondisi database saat ini.
     *
     * @param  array|null  $pendingTasks  tugas tambahan dari payload editor yang
     *                                    belum tersimpan; dipakai agar GTK-nya
     *                                    ikut tampil pada snapshot.
     */
    public function buildSnapshot(InstitutionDecree $decree, ?array $pendingTasks = null): array
    {
        $decree->loadMissing(['academicYear', 'school', 'signer', 'teachingAssignments']);

        $school = $decree->school;
        $schoolId = $decree->school_id;
        $ayId = $decree->academic_year_id;

        $empty = [
            'version' => 1,
            'decree_id' => $decree->id,
            'decree_number' => $decree->decree_number,
            'school_id' => $schoolId,
            'school_name' => $school?->name,
            'academic_year_id' => $ayId,
            'academic_year' => $decree->academicYear?->name,
            'study_groups' => [],
            'grades' => [],
            'rows' => [],
        ];

        if (! $schoolId || ! $ayId) {
            return $empty;
        }

        // JP tugas tambahan diselaraskan ke pengaturan satuan kerja sebelum
        // matriks dihitung, agar angka lama (mis. wali kelas 12 JP) tidak
        // terus terbawa. Guru Pendamping dikecualikan (JP dari Peta).
        $workUnitId = $school?->work_unit_id;
        if ($workUnitId) {
            app(\App\Services\AdditionalTaskHours::class)->selaraskan(
                $schoolId,
                $ayId,
                $workUnitId,
                $decree->id,
            );
        }

        $crossUnits = GtkCrossUnitAssignment::with('homeWorkUnit:id,name')
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->active()
            ->get()
            ->keyBy('user_id');

        $tasks = OtherTeacherTask::with([
            'additionalTaskType:id,nama,kode',
            'studyGroup:id,name',
            'pendampingSubjects.subject:id,name',
            'pendampingSubjects.studyGroup:id,name',
        ])
            ->where('academic_year_id', $ayId)
            ->where('school_id', $schoolId)
            ->where(fn ($q) => $q->where('decree_id', $decree->id)->orWhereNull('decree_id'))
            ->where('is_active', true)
            ->get();

        $assignedTeacherIds = $decree->teachingAssignments
            ->where('status', 'active')
            ->pluck('teacher_id');

        $teacherIds = collect(SchoolGroupService::userIdsForSchool($schoolId))
            ->merge($crossUnits->keys())
            ->merge($tasks->pluck('teacher_id'))
            ->merge($assignedTeacherIds)
            ->unique()
            ->values();

        // Tugas tambahan yang belum tersimpan (payload editor) juga menentukan
        // siapa yang harus tampil. Tanpa ini, GTK baru yang hanya memegang
        // tugas pada SK tidak muncul dan isiannya hilang saat simpan.
        if (is_array($pendingTasks)) {
            $teacherIds = $teacherIds
                ->merge(collect($pendingTasks)->pluck('teacher_id')->filter())
                ->unique()
                ->values();
        }

        $nonTeachingIds = usersHavingPermission('general_staff.ineligible');

        // GTK yang sudah terikat penugasan/tugas SK ini TIDAK boleh disaring
        // keluar: ia masih bagian SK, jadi barisnya harus tetap ada agar
        // matriks dan editornya sama-sama menampilkannya.
        $teachers = User::query()
            ->when(! empty($nonTeachingIds), fn ($q) => $q->where(fn ($w) => $w
                ->whereNotIn('users.id', $nonTeachingIds)
                ->orWhereIn('users.id', $teacherIds->filter(fn ($id) => $assignedTeacherIds->contains($id)
                    || $tasks->pluck('teacher_id')->contains($id)
                    || collect($pendingTasks ?? [])->pluck('teacher_id')->contains($id)))))
            ->whereIn('users.id', $teacherIds)
            ->orderBy('name')
            ->get();

        $subjects = Subject::query()
            ->where(fn ($q) => $q->where('school_id', $schoolId)->orWhereNull('school_id'))
            ->orderBy('name')
            ->get();

        $studyGroups = StudyGroup::with('gradeLevel:id,name,level')
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->where('is_active', true)
            ->get()
            ->sortBy(fn ($sg) => [$sg->gradeLevel->level ?? 0, $sg->name])
            ->values();

        $activeAssignments = $decree->teachingAssignments->where('status', 'active');

        $matrix = [];
        foreach ($activeAssignments as $assignment) {
            $matrix[$assignment->teacher_id][$assignment->subject_id][$assignment->study_group_id] = (int) $assignment->weekly_hours;
        }

        $teacherPositions = $this->resolveTeacherPositions($teachers, $crossUnits, $decree, $school);

        [$positionOptions, $positionOrder] = $this->positionOrdering();

        $ordering = app(DecreePositionOrdering::class);
        $orderedTeachers = $teachers->sortBy(
            fn ($teacher) => $ordering->sortKeyWithMaster(
                $teacherPositions[$teacher->id] ?? '',
                (string) $teacher->name,
                $positionOrder
            )
        )->values();

        $rows = [];
        foreach ($orderedTeachers as $teacher) {
            $teacherAssignments = $activeAssignments->where('teacher_id', $teacher->id);
            $teacherTasks = $tasks->where('teacher_id', $teacher->id);

            // Semua GTK pada roster tetap ditampilkan, termasuk Kepala/Staf Tata
            // Usaha yang tidak mengajar. Ini menyamakan detail & cetak dengan
            // halaman Buat SK yang memang menampilkan seluruh roster.
            $subjectRows = [];
            $sebaran = 0;

            foreach ($teacherAssignments->groupBy('subject_id') as $subjectId => $subjectAssignments) {
                $hours = [];
                $rowTotal = 0;

                foreach ($studyGroups as $sg) {
                    $value = $matrix[$teacher->id][$subjectId][$sg->id] ?? null;
                    $hours[$sg->id] = $value;

                    if ($value) {
                        $rowTotal += $value;
                    }
                }

                // Jam di luar rombel tahun ajaran ini tetap dihitung: rombel
                // bisa dinonaktifkan, dan jam guru tidak boleh hilang dari SK.
                $extra = collect($matrix[$teacher->id][$subjectId] ?? [])
                    ->reject(fn ($value, $groupId) => $studyGroups->contains('id', $groupId))
                    ->sum();
                $rowTotal += (int) $extra;

                $sebaran += $rowTotal;

                $subjectRows[] = [
                    'subject_id' => $subjectId,
                    'subject_name' => $subjects->firstWhere('id', $subjectId)?->name ?? '-',
                    'is_coordinator' => (bool) ($subjectAssignments->first()?->is_coordinator),
                    'hours' => $hours,
                    'total' => $rowTotal,
                ];
            }

            $taskRows = $teacherTasks->map(fn ($task) => [
                'id' => $task->id,
                'name' => $task->additionalTaskType?->nama ?? $task->task_name,
                'task_code' => $task->additionalTaskType?->kode ?? $task->task_code,
                'study_group_id' => $task->study_group_id,
                'study_group_name' => $task->studyGroup?->name,
                'weekly_hours' => (int) $task->weekly_hours,
                // Guru Pendamping: rincian mapel beserta kelasnya.
                'pendamping' => $task->pendampingSubjects
                    ->groupBy(fn ($p) => (string) $p->subject_id)
                    ->map(fn ($pairs) => [
                        'subject' => $pairs->first()->subject?->name ?? '-',
                        'rombel' => $pairs->map(fn ($p) => $p->studyGroup?->name)->filter()->values()->all(),
                    ])
                    ->values()
                    ->all(),
            ])->values()->all();

            $taskHours = (int) $teacherTasks->sum('weekly_hours');
            $cross = $crossUnits->get($teacher->id);

            $rows[] = [
                'teacher_id' => $teacher->id,
                'teacher_name' => $teacher->name,
                'teacher_role' => $teacher->getRoleNames()->first(),
                'position' => $teacherPositions[$teacher->id] ?? 'GTK',
                'external' => (bool) $cross,
                'home_work_unit' => $cross?->homeWorkUnit?->name,
                'subjects' => $subjectRows,
                'tasks' => $taskRows,
                'task_hours' => $taskHours,
                'sebaran' => $sebaran,
                'total_hours' => $sebaran + $taskHours,
            ];
        }

        $grades = $studyGroups
            ->groupBy(fn ($sg) => $sg->gradeLevel->level ?? 0)
            ->sortKeys()
            ->map(fn ($groups, $level) => [
                'level' => (int) $level,
                'name' => $groups->first()->gradeLevel->name ?? "Kelas {$level}",
                'groups' => $groups->map(fn ($sg) => ['id' => $sg->id, 'name' => $sg->name])->values()->all(),
            ])
            ->values()
            ->all();

        return array_merge($empty, [
            'study_groups' => $studyGroups->map(fn ($sg) => [
                'id' => $sg->id,
                'name' => $sg->name,
                'grade_name' => $sg->gradeLevel->name ?? null,
                'level' => $sg->gradeLevel->level ?? 0,
            ])->values()->all(),
            'grades' => $grades,
            'rows' => $rows,
        ]);
    }

    /**
     * Ubah snapshot menjadi variabel view yang dipakai halaman detail & cetak.
     */
    public function toViewData(array $snapshot, bool $isSnapshot = true, $snapshotAt = null): array
    {
        $studyGroups = collect($snapshot['study_groups'] ?? [])->map(fn ($sg) => (array) $sg);

        return [
            'matrixRows' => $snapshot['rows'] ?? [],
            'sortedGrades' => $snapshot['grades'] ?? [],
            'studyGroups' => $studyGroups,
            'matrixIsSnapshot' => $isSnapshot,
            'matrixSnapshotAt' => $snapshotAt,
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // PENYIMPANAN MATRIKS
    // ─────────────────────────────────────────────────────────────

    /**
     * Sinkronkan matriks SK dengan payload editor/import.
     *
     * Payload assignments: teacher_id => subject_id => study_group_id => jam
     * (jam boleh berupa array ['hours' => 3, 'is_coordinator' => true]).
     * Payload tasks: daftar baris tugas tambahan.
     */
    public function sync(
        InstitutionDecree $decree,
        ?array $assignments,
        ?array $tasks = [],
        ?string $schoolId = null,
        bool $replaceTasks = true,
        bool $allowEmpty = false
    ): array {
        $schoolId = $decree->school_id ?: $schoolId;

        if (! $schoolId || ! $decree->academic_year_id) {
            throw new \InvalidArgumentException('Sekolah dan tahun ajaran SK wajib terisi.');
        }

        // Penjaga anti-kosong: payload kosong hampir selalu berarti editor
        // gagal memuat isi (skrip berhenti, draft kosong, sesi habis), bukan
        // pengguna sengaja mengosongkan SK. Tanpa penjaga ini, seluruh
        // penugasan SK terhapus dan buku nilainya ikut nonaktif.
        if (! $allowEmpty) {
            $this->assertPayloadTidakMengosongkan($decree, $assignments);
        }

        // Seluruh isi SK diganti sekaligus: jalankan dalam mode massal agar
        // pemicu analisis beban kerja per baris tidak dijalankan ratusan kali
        // (satu simpanan 441 baris sebelumnya memicu 503 analisis penuh).
        // Analisis tetap dijalankan sekali setelah blok ini selesai.
        return PenugasanMassal::jalankan(
            fn () => TransaksiKunci::jalankan(function () use ($decree, $assignments, $tasks, $schoolId, $replaceTasks) {
                $result = $assignments === null
                    ? [
                        'assignments_created' => 0,
                        'assignments_updated' => 0,
                        'assignments_deleted' => 0,
                        'assignments_skipped' => 0,
                        'books_created' => 0,
                        'messages' => [],
                    ]
                    : $this->syncAssignments($decree, $assignments, $schoolId);

                $taskResult = $tasks === null
                    ? [
                        'tasks_created' => 0,
                        'tasks_updated' => 0,
                        'tasks_deleted' => 0,
                        'tasks_skipped' => 0,
                        'messages' => [],
                    ]
                    : $this->syncTasks($decree, $tasks, $schoolId, $replaceTasks);

                return array_merge($result, $taskResult);
            }),
            'InstitutionDecreeSync',
        );
    }

    /**
     * Tolak payload yang menghapus seluruh isi SK.
     *
     * Bila database sudah punya penugasan aktif dan payload penugasan datang
     * kosong, penyimpanan dibatalkan dengan pesan yang menyebut jalan
     * keluarnya. Untuk benar-benar mengosongkan SK, gunakan tombol Kosongkan
     * di editor (payload dikirim dengan penanda allow_empty).
     *
     * Tugas tambahan tidak dijadikan syarat: SK boleh berisi tugas saja, dan
     * editor selalu mengirim daftar tugas (kosong bila memang tidak ada).
     */
    private function assertPayloadTidakMengosongkan(InstitutionDecree $decree, ?array $assignments): void
    {
        $aktif = TeachingAssignment::where('decree_id', $decree->id)
            ->where('status', 'active')
            ->count();

        if ($aktif === 0) {
            return;
        }

        $kirimPenugasan = $assignments === null || $assignments !== [];

        if (! $kirimPenugasan) {
            throw new \DomainException(
                'Data matriks yang dikirim kosong, padahal SK ini masih berisi penugasan mengajar. '
                .'Penyimpanan dibatalkan agar data tidak terhapus. Muat ulang halaman lalu simpan '
                .'kembali; untuk mengosongkan seluruh isi SK gunakan tombol Kosongkan.'
            );
        }

        // Payload parsial juga berbahaya: bila editor gagal memuat sebagian
        // baris (mis. mapel tertentu tidak termuat), syncAssignments melihat
        // baris yang tidak dikirim sebagai "dicabut" lalu menghapusnya. Pada
        // 2026-12-03 satu simpanan seperti ini mencabut 439 dari 441 baris.
        // Penurunan isi yang wajar terjadi sedikit demi sedikit lewat editor,
        // jadi tolak bila payload lebih kecil dari isi SK saat ini. Penurunan
        // besar tetap bisa dilakukan lewat tombol Kosongkan (allow_empty).
        $pasangan = 0;
        foreach ((array) $assignments as $subjects) {
            foreach ((array) $subjects as $groups) {
                foreach ((array) $groups as $hours) {
                    if ((float) $hours > 0) {
                        $pasangan++;
                    }
                }
            }
        }

        if ($pasangan < $aktif) {
            throw new \DomainException(
                'Data matriks yang dikirim hanya memuat '.$pasangan.' penugasan, padahal SK ini '
                .'memiliki '.$aktif.' penugasan aktif. Penyimpanan dibatalkan agar data tidak '
                .'terhapus. Muat ulang halaman lalu simpan kembali; bila memang ingin mengurangi '
                .'isi SK secara besar-besaran, gunakan tombol Kosongkan lebih dulu.'
            );
        }
    }

    private function syncAssignments(InstitutionDecree $decree, array $assignments, string $schoolId): array
    {
        $ayId = $decree->academic_year_id;
        $messages = [];
        $skipped = 0;

        $teacherIds = collect($assignments)->keys()->filter()->unique()->values();
        $validTeachers = User::whereIn('id', $teacherIds)->pluck('id')->map(fn ($id) => (string) $id)->flip();

        $subjectIds = collect($assignments)->flatMap(fn ($subjects) => array_keys((array) $subjects))->unique()->values();
        $validSubjects = Subject::whereIn('id', $subjectIds)
            ->where(fn ($q) => $q->where('school_id', $schoolId)->orWhereNull('school_id'))
            ->get()
            ->keyBy(fn ($subject) => (string) $subject->id);

        $groupIds = collect($assignments)
            ->flatMap(fn ($subjects) => collect($subjects)->flatMap(fn ($groups) => array_keys((array) $groups)))
            ->unique()
            ->values();
        $validGroups = StudyGroup::whereIn('id', $groupIds)
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->get()
            ->keyBy(fn ($group) => (string) $group->id);

        $crossUnits = GtkCrossUnitAssignment::where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->active()
            ->get()
            ->keyBy('user_id');

        $desired = [];

        foreach ($assignments as $teacherId => $subjects) {
            if (! $validTeachers->has((string) $teacherId)) {
                $skipped++;
                $messages[] = "GTK tidak ditemukan: {$teacherId}";

                continue;
            }

            foreach ((array) $subjects as $subjectId => $groups) {
                $subject = $validSubjects->get((string) $subjectId);

                if (! $subject) {
                    $skipped++;
                    $messages[] = "Mata pelajaran tidak ditemukan: {$subjectId}";

                    continue;
                }

                foreach ((array) $groups as $groupId => $value) {
                    $hours = is_array($value) ? (int) ($value['hours'] ?? 0) : (int) $value;
                    $isCoordinator = is_array($value) ? (bool) ($value['is_coordinator'] ?? false) : false;

                    if ($hours <= 0) {
                        continue;
                    }

                    if (! $validGroups->has((string) $groupId)) {
                        $skipped++;
                        $messages[] = "Rombel tidak ditemukan pada tahun ajaran SK: {$groupId}";

                        continue;
                    }

                    $desired["{$teacherId}|{$subjectId}|{$groupId}"] = [
                        'teacher_id' => $teacherId,
                        'subject_id' => $subjectId,
                        'study_group_id' => $groupId,
                        'weekly_hours' => $hours,
                        'is_coordinator' => $isCoordinator,
                    ];
                }
            }
        }

        // Ikut baca baris yang sudah dihapus lunak: unique index
        // (decree+teacher+rombel+mapel) tidak memperhitungkan deleted_at,
        // jadi penugasan yang pernah dihapus harus dipulihkan, bukan dibuat
        // ulang — kalau tidak, penyimpanan matriks gagal karena duplikat.
        $existing = TeachingAssignment::withTrashed()
            ->where('decree_id', $decree->id)
            ->lockForUpdate()
            ->get()
            ->keyBy(fn ($row) => "{$row->teacher_id}|{$row->subject_id}|{$row->study_group_id}");

        $deleted = 0;
        $removedRows = [];
        foreach ($existing as $key => $row) {
            if (! isset($desired[$key])) {
                $removedRows[] = $row->only(['teacher_id', 'subject_id', 'study_group_id']);
                // Baris dicabut harus berhenti dihitung "aktif" walaupun baris
                // fisiknya disimpan (soft delete) untuk riwayat.
                $row->forceFill(['status' => 'inactive'])->save();
                $row->delete();
                $deleted++;
            }
        }

        // Baris SK dihapus: buku nilai TIDAK dinonaktifkan dan TIDAK
        // dipindah paksa. Nilai yang sudah diisi tetap dapat dibuka oleh guru
        // yang tercatat di bukunya (dan dilihat pimpinan). Bila masih ada
        // guru aktif lain pada konteks yang sama, guru itulah yang berhak
        // mengubah bukunya — kepemilikan dipindahkan ke guru tersebut.
        $semester = AcademicYear::find($ayId)?->semester ?? 'ganjil';
        foreach ($removedRows as $removed) {
            $replacement = TeachingAssignment::where('subject_id', $removed['subject_id'])
                ->where('study_group_id', $removed['study_group_id'])
                ->where('academic_year_id', $ayId)
                ->where('status', 'active')
                ->where('teacher_id', '!=', $removed['teacher_id'])
                ->value('teacher_id');

            // Tidak ada guru aktif lain: buku tetap milik guru lama
            // (is_active dibiarkan, tidak diubah).
            if (! $replacement) {
                continue;
            }

            // Sudah ada buku milik guru pengganti pada konteks ini (data lama
            // ganda). Buku guru lama TIDAK boleh ikut dipindah — itu membuat
            // dua buku dengan guru + konteks sama dan menyalahi aturan unik
            // warisan. Cukup dinonaktifkan: nilainya tetap tersimpan pada
            // buku lama dan dapat dibuka pemiliknya.
            $alreadyOwned = TeacherAdminBook::where('teacher_id', $replacement)
                ->where('subject_id', $removed['subject_id'])
                ->where('study_group_id', $removed['study_group_id'])
                ->where('academic_year_id', $ayId)
                ->where('semester', $semester)
                ->exists();

            if ($alreadyOwned) {
                // Buku guru lama hanya ditandai bila benar-benar kosong.
                // Buku berisi nilai dibiarkan: nilai yang sudah diisi tidak
                // boleh lenyap dari Buku Nilai Saya hanya karena guru
                // pengganti sudah punya buku sendiri di konteks ini.
                TeacherAdminBook::where('teacher_id', $removed['teacher_id'])
                    ->where('subject_id', $removed['subject_id'])
                    ->where('study_group_id', $removed['study_group_id'])
                    ->where('academic_year_id', $ayId)
                    ->where('semester', $semester)
                    ->where('is_active', true)
                    ->get()
                    ->filter(fn (TeacherAdminBook $book) => ! $this->bookHasNilai($book))
                    ->each(fn (TeacherAdminBook $book) => $book->forceFill(['is_active' => false])->save());

                continue;
            }

            TeacherAdminBook::where('teacher_id', $removed['teacher_id'])
                ->where('subject_id', $removed['subject_id'])
                ->where('study_group_id', $removed['study_group_id'])
                ->where('academic_year_id', $ayId)
                ->where('semester', $semester)
                ->update(['teacher_id' => $replacement]);
        }

        $created = 0;
        $updated = 0;
        $booksCreated = 0;
        $kktpCache = [];

        foreach ($desired as $key => $row) {
            $model = $existing->get($key);
            $payload = [
                'decree_id' => $decree->id,
                'teacher_id' => $row['teacher_id'],
                'subject_id' => $row['subject_id'],
                'study_group_id' => $row['study_group_id'],
                'school_id' => $schoolId,
                'academic_year_id' => $ayId,
                'weekly_hours' => $row['weekly_hours'],
                'role' => $model?->role ?? 'guru_mapel',
                'status' => 'active',
                'assignment_source' => $crossUnits->has($row['teacher_id']) ? 'pondok' : 'unit',
                'gtk_cross_unit_assignment_id' => $crossUnits->get($row['teacher_id'])?->id,
                'is_coordinator' => $row['is_coordinator'] || (bool) $model?->is_coordinator,
            ];

            if ($model) {
                if ($model->trashed()) {
                    $model->restore();
                }
                $model->update($payload);
                $updated++;
            } else {
                TeachingAssignment::create($payload);
                $created++;
            }

            // Buku admin harus ada untuk setiap penugasan aktif, termasuk saat SK baru dibuat.
            $group = $validGroups->get((string) $row['study_group_id']);
            $gradeLevelId = $group?->grade_level_id;
            $kktpKey = $row['subject_id'].'|'.$gradeLevelId;
            if (! array_key_exists($kktpKey, $kktpCache)) {
                $kktpCache[$kktpKey] = $gradeLevelId
                    ? SubjectKktp::where('subject_id', $row['subject_id'])
                        ->where('grade_level_id', $gradeLevelId)
                        ->where('academic_year_id', $ayId)
                        ->where('semester', $semester)
                        ->first()
                    : null;
            }

            // Satu konteks (mapel + rombel + TA + semester) hanya punya SATU
            // buku nilai. SK baru tidak membuat buku kedua: kepemilikan buku
            // yang sudah ada dipindahkan ke guru pada SK ini, dan nilai di
            // dalamnya tidak disentuh. Buku lama yang pernah terlanjur ganda
            // dirapikan terpisah lewat `books:merge-contexts`.
            // Buku milik guru pada SK ini diutamakan: bila konteks ini punya
            // buku ganda warisan data lama, memakai buku orang lain akan
            // menabrak aturan unik guru + konteks.
            $book = TeacherAdminBook::query()
                ->where('subject_id', $row['subject_id'])
                ->where('study_group_id', $row['study_group_id'])
                ->where('academic_year_id', $ayId)
                ->where('semester', $semester)
                ->orderByRaw('case when teacher_id = ? then 0 else 1 end', [$row['teacher_id']])
                ->orderBy('created_at')
                ->first();

            if ($book) {
                // Buku milik guru lain pada konteks ganda: dinonaktifkan, bukan
                // dipindah. Aturan unik guru + konteks masih berlaku di
                // database produksi, jadi memindahkannya akan gagal simpan.
                //
                // Buku yang SUDAH berisi nilai tidak ikut dinonaktifkan: nilai
                // guru lama (mis. IPA 9A milik pengampu sebelumnya) akan hilang
                // dari daftar Buku Nilai Saya walau datanya masih ada. Buku
                // kosong saja yang ditandai, supaya tidak dihitung ganda.
                TeacherAdminBook::query()
                    ->where('subject_id', $row['subject_id'])
                    ->where('study_group_id', $row['study_group_id'])
                    ->where('academic_year_id', $ayId)
                    ->where('semester', $semester)
                    ->whereKeyNot($book->id)
                    ->where('is_active', true)
                    ->get()
                    ->filter(fn (TeacherAdminBook $lain) => ! $this->bookHasNilai($lain))
                    ->each(fn (TeacherAdminBook $lain) => $lain->forceFill(['is_active' => false])->save());

                $book->forceFill([
                    'teacher_id' => $row['teacher_id'],
                    'school_id' => $book->school_id ?: $schoolId,
                    'decree_id' => $decree->id,
                    'kktp_id' => $book->kktp_id ?: $kktpCache[$kktpKey]?->id,
                    'is_active' => true,
                ])->save();
            } else {
                $book = TeacherAdminBook::create([
                    'teacher_id' => $row['teacher_id'],
                    'subject_id' => $row['subject_id'],
                    'study_group_id' => $row['study_group_id'],
                    'school_id' => $schoolId,
                    'academic_year_id' => $ayId,
                    'semester' => $semester,
                    'decree_id' => $decree->id,
                    'kktp_id' => $kktpCache[$kktpKey]?->id,
                    'is_active' => true,
                    'context_key' => TeacherAdminBook::contextKeyFor(
                        $row['subject_id'],
                        $row['study_group_id'],
                        $ayId,
                        $semester,
                    ),
                ]);
            }

            if ($book->wasRecentlyCreated) {
                $booksCreated++;
            }
        }

        return [
            'assignments_created' => $created,
            'assignments_updated' => $updated,
            'assignments_deleted' => $deleted,
            'assignments_skipped' => $skipped,
            'books_created' => $booksCreated,
            'messages' => $messages,
        ];
    }

    /**
     * Apakah buku ini sudah berisi nilai yang diisi guru.
     *
     * Dipakai sebelum menonaktifkan buku ganda: buku kosong boleh ditandai
     * agar tidak dihitung ganda, tetapi buku berisi nilai harus tetap
     * terbuka bagi pemiliknya.
     */
    private function bookHasNilai(TeacherAdminBook $book): bool
    {
        return DB::table('admin_nilai_sumatif')->where('admin_book_id', $book->id)->exists()
            || DB::table('admin_nilai_formatif')->where('admin_book_id', $book->id)->exists()
            || DB::table('admin_catatan_guru')->where('admin_book_id', $book->id)->exists()
            || DB::table('penghargaan_akademik')->where('admin_book_id', $book->id)->exists();
    }

    /**
     * Payload pasangan mapel–kelas dari klien: [{subject_id, group_ids: []}].
     *
     * @return array<string, array<int, string>>
     */
    private function pendampingPayload(array $task): array
    {
        $rows = $task['pendamping'] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        $payload = [];
        foreach ($rows as $row) {
            if (! is_array($row) || empty($row['subject_id'])) {
                continue;
            }
            // Mapel tanpa kelas tetap dipertahankan: kelas dicentang pada
            // kolom rombel, jadi mapel bisa tersimpan lebih dulu.
            $groups = array_values(array_filter(array_map('strval', (array) ($row['group_ids'] ?? []))));
            $payload[(string) $row['subject_id']] = $groups;
        }

        return $payload;
    }

    /**
     * Simpan ulang pasangan mapel–kelas milik satu tugas.
     *
     * @param  array<string, array<int, string>>|null  $pairs
     * @param  array{replace?: bool, shown?: array<string, bool>|null}  $refs
     */
    private function syncPendampingPairs(OtherTeacherTask $task, ?array $pairs, array $refs = []): void
    {
        if ($pairs === null) {
            return;
        }

        // Editor mengirim 'ref' untuk setiap pasangan yang tampil (kunci
        // mapel–kelas). Dengan begitu pasangan yang disembunyikan editor —
        // mis. milik tugas lain pada SK yang sama — tidak ikut terhapus.
        $replace = (bool) ($refs['replace'] ?? false);
        $shown = $refs['shown'] ?? null;

        $existing = $task->pendampingSubjects()->get();
        $keep = [];
        if (! $replace && $shown !== null) {
            foreach ($existing as $row) {
                $key = (string) $row->subject_id.'|'.(string) $row->study_group_id;
                if (! isset($shown[$key])) {
                    $keep[$key] = (string) $row->subject_id.'|'.(string) $row->study_group_id;
                }
            }
        }

        $existing->each(fn ($row) => $row->delete());

        $rows = [];
        foreach ($pairs as $subjectId => $groupIds) {
            // Tanpa kelas: tetap satu baris dengan study_group_id NULL, agar
            // mapel tidak hilang dan JP menunggu kelasnya dipilih.
            if ($groupIds === []) {
                $groupIds = [null];
            }

            foreach ($groupIds as $groupId) {
                $rows[(string) $subjectId.'|'.(string) $groupId] = [$subjectId, $groupId];
            }
        }
        // Gabungkan, bukan timpa: pasangan tersembunyi yang kebetulan sama
        // dengan kiriman editor tidak boleh hilang.
        foreach ($keep as $key => $raw) {
            if (isset($rows[$key])) {
                continue;
            }
            [$subjectId, $groupId] = explode('|', $raw, 2);
            $rows[$key] = [$subjectId, $groupId === '' ? null : $groupId];
        }

        foreach ($rows as [$subjectId, $groupId]) {
            OtherTeacherTaskSubject::create([
                'other_teacher_task_id' => $task->id,
                'subject_id' => $subjectId,
                'study_group_id' => $groupId,
            ]);
        }
    }

    private function syncTasks(InstitutionDecree $decree, array $tasks, string $schoolId, bool $replace): array
    {
        $ayId = $decree->academic_year_id;
        $workUnitId = School::find($schoolId)?->work_unit_id;
        $messages = [];
        $skipped = 0;

        // Baris milik SK ini boleh dihapus saat tidak lagi ada di payload.
        $managed = OtherTeacherTask::where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->where('decree_id', $decree->id)
            ->lockForUpdate()
            ->get();

        // Baris lama (belum terikat SK) ikut dikenali agar tidak terduplikasi;
        // ketika disentuh, baris tersebut dipindahkan ke SK ini.
        $legacy = OtherTeacherTask::where('school_id', $schoolId)
            ->where('academic_year_id', $ayId)
            ->whereNull('decree_id')
            ->get();

        $candidates = $managed->merge($legacy);
        $used = [];
        $created = 0;
        $updated = 0;

        foreach ($tasks as $task) {
            $teacherId = $task['teacher_id'] ?? null;
            $name = trim((string) ($task['task_name'] ?? ''));

            if (! $teacherId || $name === '') {
                $skipped++;

                continue;
            }

            if (! User::whereKey($teacherId)->exists()) {
                $skipped++;
                $messages[] = "GTK tugas tambahan tidak ditemukan: {$teacherId}";

                continue;
            }

            $studyGroupId = $task['study_group_id'] ?? null;
            if ($studyGroupId) {
                $validGroup = StudyGroup::whereKey($studyGroupId)
                    ->where('school_id', $schoolId)
                    ->where('academic_year_id', $ayId)
                    ->exists();

                if (! $validGroup) {
                    $skipped++;
                    $messages[] = "Rombel tugas tambahan tidak ditemukan: {$studyGroupId}";
                    $studyGroupId = null;
                }
            }

            $type = AdditionalTaskType::resolve(
                $task['additional_task_type_id'] ?? null,
                $name,
                $task['task_code'] ?? null
            );

            $code = $type?->kode
                ?: ($task['task_code'] ?? null)
                ?: 'custom-'.Str::slug($name);
            $code = Str::limit((string) $code, 50, '');

            // Guru Pendamping: simpan pasangan mapel–kelas dan hitung JP dari
            // Peta Kurikulum, mengabaikan angka JP kiriman klien.
            $pairs = [];
            if ($type?->isGuruPendamping()) {
                $pairs = $this->pendamping->pairing($type, $this->pendampingPayload($task));
                $studyGroupId = null;

                $withoutGroup = collect($pairs)->filter(fn ($groups) => $groups === [])->count();
                if ($withoutGroup > 0) {
                    // JP tetap 0 untuk mapel itu sampai kelasnya dicentang.
                    $messages[] = "{$name}: {$withoutGroup} mapel belum memiliki kelas; centang rombel pada matriks agar JP-nya dihitung.";
                }
            }

            $payload = [
                'teacher_id' => $teacherId,
                'school_id' => $schoolId,
                'work_unit_id' => $workUnitId,
                'academic_year_id' => $ayId,
                'decree_id' => $decree->id,
                'additional_task_type_id' => $type?->id,
                'study_group_id' => $studyGroupId,
                'task_name' => $type?->nama ?? $name,
                'task_code' => $code,
                'weekly_hours' => $pairs
                    ? $this->pendamping->totalHours($type, $pairs, $schoolId)
                    : max(0, (int) ($task['weekly_hours'] ?? 0)),
                'is_active' => true,
            ];

            $model = null;
            if (! empty($task['id'])) {
                $model = $candidates->firstWhere('id', $task['id']);
            }

            if (! $model) {
                $model = $candidates->first(fn ($row) => $row->teacher_id === $teacherId
                    && (string) $row->task_code === (string) $code
                    && (string) ($row->study_group_id ?? '') === (string) ($studyGroupId ?? ''));
            }

            if ($model) {
                $model->update($payload);
                $used[$model->id] = true;
                $updated++;
            } else {
                $model = OtherTeacherTask::create($payload);
                $used[$model->id] = true;
                $created++;
            }

            $this->syncPendampingPairs($model, $type?->isGuruPendamping() ? $pairs : null, [
                'replace' => (bool) ($task['pendamping_replace'] ?? false),
                'shown' => is_array($task['pendamping_shown'] ?? null)
                    ? array_fill_keys(array_map('strval', $task['pendamping_shown']), true)
                    : null,
            ]);
        }

        $deleted = 0;
        if ($replace) {
            // Tugas yang tidak lagi dikirim editor: baris yang dipegang SK
            // disimpan ulang di daftar database (ditandai lampiran saja),
            // bukan dihapus. Menu lain bisa menautkannya ke SK yang sama,
            // sehingga menghapus baris di sini berarti kehilangan data yang
            // tidak pernah dilihat di editor.
            foreach ($managed as $row) {
                if (! isset($used[$row->id])) {
                    $row->pendampingSubjects()->delete();
                    // Diarsipkan sebagai tugas tahun ajaran ini tanpa SK.
                    $row->update(['decree_id' => null, 'is_active' => false]);
                    $deleted++;
                }
            }
        }

        return [
            'tasks_created' => $created,
            'tasks_updated' => $updated,
            'tasks_deleted' => $deleted,
            'tasks_skipped' => $skipped,
            'messages' => $messages,
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // DATA EDITOR (halaman Edit SK & Matriks)
    // ─────────────────────────────────────────────────────────────

    public function editorData(InstitutionDecree $decree): array
    {
        $decree->loadMissing(['academicYear', 'school']);

        $teacherIds = app(\App\Services\TeacherRosterService::class)->idsForSchool($decree->school_id);
        $assignedTeacherIds = $decree->teachingAssignments()->pluck('teacher_id')->unique()->all();
        $taskTeacherIds = OtherTeacherTask::where('academic_year_id', $decree->academic_year_id)
            ->when($decree->school_id, fn ($q) => $q->where('school_id', $decree->school_id))
            ->where(fn ($q) => $q->where('decree_id', $decree->id)->orWhereNull('decree_id'))
            ->pluck('teacher_id')
            ->unique()
            ->all();

        $crossUnitIds = GtkCrossUnitAssignment::where('school_id', $decree->school_id)
            ->where('academic_year_id', $decree->academic_year_id)
            ->active()
            ->pluck('user_id')
            ->all();

        $teachers = User::where(function ($q) use ($teacherIds, $assignedTeacherIds, $taskTeacherIds) {
            $q->whereIn('id', $teacherIds)
                ->orWhereIn('id', $assignedTeacherIds)
                ->orWhereIn('id', $taskTeacherIds);
        })
            ->when($decree->school_id, fn ($q) => $q->where(function ($q) use ($decree, $crossUnitIds, $assignedTeacherIds, $taskTeacherIds) {
                $q->whereHas('employments', fn ($e) => $e->where('school_id', $decree->school_id))
                    ->orWhereIn('id', array_unique(array_merge($crossUnitIds, $assignedTeacherIds, $taskTeacherIds)));
            }))
            ->orderBy('name')
            ->get();

        $subjects = Subject::query()
            ->when($decree->school_id, fn ($q) => $q->where(fn ($s) => $s->where('school_id', $decree->school_id)->orWhereNull('school_id')))
            ->orderBy('name')
            ->get();

        $studyGroups = collect();
        if ($decree->school_id && $decree->academic_year_id) {
            $studyGroups = StudyGroup::with('gradeLevel:id,name,level')
                ->where('school_id', $decree->school_id)
                ->where('academic_year_id', $decree->academic_year_id)
                ->where('is_active', true)
                ->get()
                ->sortBy(fn ($sg) => [$sg->gradeLevel->level ?? 0, $sg->name])
                ->values();
        }

        $existing = $decree->teachingAssignments()
            ->where('status', 'active')
            ->get()
            ->keyBy(fn ($a) => "{$a->teacher_id}|{$a->subject_id}|{$a->study_group_id}");

        $otherTasks = OtherTeacherTask::with('additionalTaskType:id,nama,kode')
            ->where('academic_year_id', $decree->academic_year_id)
            ->when($decree->school_id, fn ($q) => $q->where('school_id', $decree->school_id))
            ->where(fn ($q) => $q->where('decree_id', $decree->id)->orWhereNull('decree_id'))
            ->where('is_active', true)
            ->get()
            ->map(fn ($task) => [
                'id' => $task->id,
                'teacher_id' => $task->teacher_id,
                'task_name' => $task->additionalTaskType?->nama ?? $task->task_name,
                'task_code' => $task->additionalTaskType?->kode ?? $task->task_code,
                'weekly_hours' => (int) $task->weekly_hours,
                'study_group_id' => $task->study_group_id,
            ])
            ->values()
            ->all();

        $teacherMeta = $teachers->map(fn ($teacher) => [
            'id' => $teacher->id,
            'name' => $teacher->name,
            'role' => $teacher->getRoleNames()->first(),
            'position' => $this->resolveTeacherPositions(collect([$teacher]), collect(), $decree, $decree->school)[$teacher->id] ?? 'GTK',
        ])->values()->all();

        // Urutkan berdasarkan jabatan (Kepala > Wakil > Koordinator > ... > TU),
        // lalu urutan jabatan di master, lalu nama — sama seperti form tambah SK.
        [, $positionOrder] = $this->positionOrdering();
        $ordering = app(DecreePositionOrdering::class);
        $teacherMeta = collect($teacherMeta)->sortBy(
            fn (array $meta) => $ordering->sortKeyWithMaster(
                $meta['position'] ?? '',
                (string) ($meta['name'] ?? ''),
                $positionOrder
            )
        )->values()->all();

        $order = collect($teacherMeta)->pluck('id')->flip();
        $teachers = $teachers->sortBy(fn ($teacher) => $order->get($teacher->id, PHP_INT_MAX))->values();

        return [
            'decree' => $decree,
            'teachers' => $teachers,
            'teacherMeta' => $teacherMeta,
            'subjects' => $subjects,
            'studyGroups' => $studyGroups,
            'existing' => $existing,
            'otherTasks' => $otherTasks,
            'academicYears' => AcademicYear::orderByDesc('name')->get(),
            'signers' => $this->availableSigners($decree->school),
            'schools' => School::orderBy('name')->get(),
        ];
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER
    // ─────────────────────────────────────────────────────────────

    /**
     * Pilihan penandatangan: pemegang izin ditambah kepala sekolah satuan
     * pendidikan ini. Kepala sekolah tidak selalu memegang izin, tetapi data
     * induk tetap menjadikannya penandatangan sah.
     */
    private function availableSigners(?School $school): Collection
    {
        $signers = User::whereIn('id', usersHavingPermission('decree.signer.certifiable'))->get();

        $principal = app(SchoolLeaderService::class)->signerForSchool($school);
        if ($principal && ! $signers->contains('id', $principal->id)) {
            $signers = $signers->push($principal);
        }

        return $signers->sortBy('name')->values();
    }

    private function resolveTeacherPositions(Collection $teachers, Collection $crossUnits, InstitutionDecree $decree, ?School $school): array
    {
        $ids = $teachers->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        $workUnitId = $school?->work_unit_id;

        $structuralRows = StructuralAssignment::with('position:id,name')
            ->whereIn('user_id', $ids)
            ->where('status', 'active')
            ->when($decree->school_id, fn ($q) => $q->where('school_id', $decree->school_id))
            ->when($decree->academic_year_id, fn ($q) => $q->where('academic_year_id', $decree->academic_year_id))
            ->get()
            ->keyBy('user_id');

        $employmentRows = GtkEmployment::with('jabatanRel:id,name')
            ->whereIn('user_id', $ids)
            ->when($decree->school_id, fn ($q) => $q->where('school_id', $decree->school_id))
            ->orderByDesc('academic_year_id')
            ->get()
            ->groupBy('user_id');

        $workUnitRows = GtkWorkUnit::with('position:id,name')
            ->whereIn('user_id', $ids)
            ->get()
            ->groupBy('user_id');

        $positions = [];
        foreach ($teachers as $teacher) {
            $structural = $structuralRows->get($teacher->id);
            $employment = $employmentRows->get($teacher->id)?->first();
            $homeWorkUnitId = $crossUnits->get($teacher->id)?->home_work_unit_id;
            $targetWorkUnitId = $homeWorkUnitId ?: $workUnitId;
            $workUnitRow = $workUnitRows->get($teacher->id)?->firstWhere('work_unit_id', $targetWorkUnitId);
            $workUnitPosition = $workUnitRow?->position?->name ?? $workUnitRow?->jabatan;

            $positions[$teacher->id] = $workUnitPosition
                ?? $structural?->position?->name
                ?? $employment?->jabatanRel?->name
                ?? $employment?->jabatan
                ?? 'GTK';
        }

        return $positions;
    }

    private function positionOrdering(): array
    {
        $positions = StructuralPosition::active()
            ->whereHas('jenisGtk', fn ($q) => $q->where('nama', 'like', '%Satuan Pendidikan%'))
            ->orderBy('urutan')
            ->orderBy('name')
            ->get(['id', 'name', 'urutan'])
            ->values();

        if ($positions->isEmpty()) {
            $positions = StructuralPosition::active()
                ->orderBy('urutan')
                ->orderBy('name')
                ->get(['id', 'name', 'urutan']);
        }

        $order = $positions->mapWithKeys(fn ($position) => [mb_strtolower($position->name) => (int) $position->urutan])->all();

        return [$positions, $order];
    }
}
