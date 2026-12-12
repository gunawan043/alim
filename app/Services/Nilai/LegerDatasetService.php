<?php

namespace App\Services\Nilai;

use App\Models\AdminPresensiHarian;
use App\Models\AcademicYear;
use App\Models\LegerPresensi;
use App\Models\NilaiSumatif;
use App\Models\PembiasaanPagi;
use App\Models\RaporDistributionSetting;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\SubjectKktp;
use App\Models\TahfidzJuzProgress;
use App\Models\TeacherAdminBook;
use App\Services\RaporSubjectOrderService;
use App\Services\SubjectKktpService;
use App\Services\TahfidzRaporService;
use App\Support\NilaiRounding;
use Illuminate\Support\Facades\DB;

/**
 * Perakitan data Leger (STS/SAS) — satu sumber untuk halaman Leger, unduhan
 * Excel Leger, dan sheet Leger pada export Buku Nilai.
 *
 * Isi array hasil harus tetap kompatibel dengan LegerExport::__construct(array).
 * Perilaku lamanya SENGAJA dipertahankan apa adanya: subjectMap TIDAK memakai
 * fallback StudyGroupSubject seperti pada halaman Leger, karena file Excel yang
 * sudah beredar dibangun dari daftar mapel tersebut.
 */
class LegerDatasetService
{
    /**
     * @return array<string, mixed>
     */
    public function forGroup(
        StudyGroup $studyGroup,
        ?string $selectedAyId,
        string $selectedSem,
        string $jenis,
        string $sumber = 'semua',
        ?string $schoolId = null,
    ): array {
        $studyGroupId = $studyGroup->id;

        $selectedAy = AcademicYear::orderByDesc('name')->firstWhere('id', $selectedAyId);

        // Aturan pembulatan sekolah — sama dengan halaman leger & tab Mapel.
        $nilaiRounding = NilaiRounding::forSchool($studyGroup->school_id);
        $nilaiDecimals = 1;

        // Rata-rata leger mengikuti format angka pengaturan rapor.
        $rataDecimals = (int) (RaporDistributionSetting::forContext(
            $studyGroup->school_id, $selectedAyId, $selectedSem, $studyGroup->grade_level_id
        )?->variantLayoutSettings($jenis, 'id')['rata_decimals'] ?? 0);
        $rataRounding = $rataDecimals === 2 ? NilaiRounding::DECIMAL : $nilaiRounding;

        $subjectMap = TeacherAdminBook::with('subject')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSem)
            ->where('is_active', true)
            ->get()
            ->groupBy('subject_id')
            ->map(fn ($books, $subjectId) => $books->first())
            ->values()
            ->pluck('subject')
            ->filter()
            ->values();

        // Susunan kolom mengikuti pengaturan TINGKAT di Peta Kurikulum.
        $orderService = app(RaporSubjectOrderService::class);
        $subjectMap = $orderService->filterByTrack($subjectMap, $studyGroup->grade_level_id, $selectedAyId, $studyGroup->peminatan);
        $subjectMap = $orderService->sortSubjects($subjectMap, $studyGroup->grade_level_id, $selectedAyId, $studyGroup->peminatan);

        // Semua buku untuk kolom Pembiasaan Pagi (SAS) — sama dengan UI yang
        // mengambil Pembiasaan dari seluruh buku mapel, bukan hanya yang difilter.
        $allBookIds = TeacherAdminBook::when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSem)
            ->where('is_active', true)
            ->whereIn('subject_id', $subjectMap->pluck('id')->all())
            ->pluck('id')
            ->all();

        $legerFilter = in_array($sumber, ['pondok', 'dinas'], true) ? $sumber : 'semua';

        if ($legerFilter !== 'semua') {
            $legerSourceMeta = $orderService->structureMeta(
                $studyGroup->grade_level_id,
                $selectedAyId,
                $subjectMap->pluck('id')->all(),
            );
            $subjectMap = $subjectMap->filter(fn ($subject) => in_array(
                $legerSourceMeta->get($subject->id)?->subject_source,
                [$legerFilter, \App\Models\GradeLevelSubject::SOURCE_PONDOK_DINAS],
                true,
            ))->values();
        }

        $bobotMap = $orderService->bobotForGradeLevel(
            $studyGroup->grade_level_id,
            $selectedAyId,
            $subjectMap->pluck('id')->all(),
        );

        // KKTP yang dicetak adalah milik TINGKAT (sama dengan halaman Leger).
        $kktpLevelMap = app(SubjectKktpService::class)
            ->mapForGradeLevel($schoolId, $studyGroup->grade_level_id, $selectedAyId, $selectedSem);

        $bookMap = $subjectMap->mapWithKeys(fn ($s) => [
            $s->id => TeacherAdminBook::with('subject', 'kktp')
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('subject_id', $s->id)
                ->where('study_group_id', $studyGroupId)
                ->where('academic_year_id', $selectedAyId)
                ->where('semester', $selectedSem)
                ->where('is_active', true)
                ->first(),
        ]);

        $students = StudentClassHistory::with('student')
            ->where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $selectedAyId)
            ->orderByDesc('is_active')
            ->orderedByStudentOfGroup($studyGroupId)->get();

        $nilaiMap = [];
        if ($students->isNotEmpty() && $selectedAyId) {
            $studentIds = $students->pluck('student_id')->toArray();
            $subjectIds = $subjectMap->pluck('id')->toArray();
            $nilaiRows = NilaiSumatif::whereIn('admin_book_id',
                TeacherAdminBook::whereIn('subject_id', $subjectIds)
                    ->where('study_group_id', $studyGroupId)
                    ->where('academic_year_id', $selectedAyId)
                    ->where('semester', $selectedSem)
                    ->pluck('id')
            )->whereIn('student_id', $studentIds)->where('semester', $selectedSem)->get();
            foreach ($nilaiRows as $n) {
                $nilaiMap[$n->student_id][$n->admin_book_id] = $n;
            }
        }

        $presensiMap = $this->presensiMap($studyGroupId, $selectedAyId, $selectedSem);

        // Nilai tampil mengikuti jenis dokumen (STS → sts; SAS → NR Final fallback SAS).
        $nilaiResolved = [];
        foreach ($students as $history) {
            $sid = $history->student_id;
            foreach ($subjectMap as $subject) {
                $book = $bookMap[$subject->id] ?? null;
                if (! $book) {
                    continue;
                }
                $nilaiResolved[$sid][$book->id] = NilaiRounding::round(
                    app(TahfidzRaporService::class)->scoreFor(
                        $sid, $book, $selectedAyId, $selectedSem, $jenis, $nilaiMap[$sid][$book->id] ?? null
                    ),
                    $nilaiRounding,
                    $nilaiDecimals,
                );
            }
        }

        $jumlahJuzMap = TahfidzJuzProgress::query()
            ->whereIn('student_id', $students->pluck('student_id'))
            ->where('academic_year_id', $selectedAyId)
            ->whereIn('status', ['selesai_ziyadah', 'sudah_tasmi'])
            ->get()
            ->groupBy('student_id')
            ->map->count()
            ->all();

        // Kolom tambahan khusus SAS: Pembiasaan Pagi + Tahfidz (sama dengan UI).
        $pembiasaanMap = collect();
        $tahfidzJuzMap = collect();
        $halaqohMap = collect();

        if ($jenis === 'sas' && $students->isNotEmpty()) {
            $studentIds = $students->pluck('student_id')->all();

            if ($allBookIds !== []) {
                $pembiasaanMap = PembiasaanPagi::whereIn('admin_book_id', $allBookIds)
                    ->whereIn('student_id', $studentIds)
                    ->where('semester', $selectedSem)
                    ->orderBy('updated_at')
                    ->get()
                    ->keyBy('student_id');
            }

            if ($selectedAyId) {
                $tahfidzJuzMap = TahfidzJuzProgress::whereIn('student_id', $studentIds)
                    ->where('academic_year_id', $selectedAyId)
                    ->orderBy('juz_number')
                    ->get()
                    ->keyBy('student_id');

                $halaqohMap = DB::table('tahfidz_group_members as m')
                    ->join('tahfidz_groups as g', 'g.id', '=', 'm.tahfidz_group_id')
                    ->whereIn('m.student_id', $studentIds)
                    ->where('m.academic_year_id', $selectedAyId)
                    ->where('m.status', 'aktif')
                    ->orderBy('m.join_date')
                    ->select('m.student_id', 'g.name')
                    ->get()
                    ->keyBy('student_id');
            }
        }

        $legerAggMap = [];
        $legerJumlahMap = [];
        foreach ($students as $history) {
            $sid = $history->student_id;
            $total = 0;
            $count = 0;
            $bobotTerisi = 0.0;
            $tertimbang = 0.0;
            foreach ($subjectMap as $subject) {
                $book = $bookMap[$subject->id] ?? null;
                if (! $book) {
                    continue;
                }
                $val = $nilaiResolved[$sid][$book->id] ?? null;
                if ($val !== null) {
                    $total += $val;
                    $count++;
                    if ($jenis === 'sas') {
                        $bobot = (float) ($bobotMap[$subject->id] ?? 0);
                        $bobotTerisi += $bobot;
                        $tertimbang += $bobot * (float) $val;
                    }
                }
            }

            $legerJumlahMap[$sid] = NilaiRounding::round(
                $jenis === 'sas' ? $tertimbang : $total,
                NilaiRounding::DECIMAL,
                $nilaiDecimals,
            );

            if ($jenis === 'sas' && $bobotTerisi > 0) {
                $legerAggMap[$sid] = NilaiRounding::round($tertimbang / $bobotTerisi, $rataRounding, $rataDecimals);
            } else {
                $legerAggMap[$sid] = $count > 0
                    ? NilaiRounding::round($total / $count, $rataRounding, $rataDecimals)
                    : null;
            }
        }

        $rankMap = [];
        $sorted = collect($legerAggMap)->filter(fn ($v) => $v !== null)->sortDesc();
        $rank = 1;
        foreach ($sorted as $sid => $val) {
            $rankMap[$sid] = $rank++;
        }

        return [
            'studyGroup' => $studyGroup,
            'selectedAy' => $selectedAy,
            'selectedSem' => $selectedSem,
            'subjectMap' => $subjectMap,
            'bookMap' => $bookMap,
            'bobotMap' => $bobotMap,
            'students' => $students,
            'nilaiMap' => $nilaiMap,
            'legerAggMap' => $legerAggMap,
            'legerJumlahMap' => $legerJumlahMap,
            'rankMap' => $rankMap,
            'presensiMap' => $presensiMap,
            'jenis' => $jenis,
            'nilaiResolved' => $nilaiResolved,
            'jumlahJuzMap' => $jumlahJuzMap,
            'nilaiRounding' => $nilaiRounding,
            'nilaiDecimals' => $nilaiDecimals,
            'rataDecimals' => $rataDecimals,
            'kktpLevelMap' => $kktpLevelMap,
            'pembiasaanMap' => $pembiasaanMap,
            'tahfidzJuzMap' => $tahfidzJuzMap,
            'halaqohMap' => $halaqohMap,
            'sumber' => $legerFilter,
        ];
    }

    /**
     * Rekap presensi leger: S = hadir + terlambat, I = izin + sakit, A = alpa.
     *
     * Angka rekap yang sudah diisi manual di leger (admin_leger_presensi) selalu
     * menang; absensi harian hanya menjadi nilai awal sebelum rekap diisi.
     * Kunci hasil = student_id, nilai = ['s' => int, 'i' => int, 'a' => int].
     *
     * @return array<string, array{s: int, i: int, a: int}>
     */
    public function presensiMap(?string $studyGroupId, ?string $academicYearId, ?string $semester): array
    {
        if (! $studyGroupId || ! $academicYearId || ! $semester) {
            return [];
        }

        $map = [];

        $presensiRaw = AdminPresensiHarian::where('academic_year_id', $academicYearId)
            ->where('study_group_id', $studyGroupId)
            ->where('semester', $semester)
            ->get()
            ->groupBy('student_id');

        foreach ($presensiRaw as $sid => $rows) {
            $map[$sid] = [
                's' => $rows->filter(fn ($r) => in_array($r->status, ['hadir', 'terlambat'], true))->count(),
                'i' => $rows->filter(fn ($r) => in_array($r->status, ['izin', 'sakit'], true))->count(),
                'a' => $rows->where('status', 'alpa')->count(),
            ];
        }

        $manual = LegerPresensi::where('study_group_id', $studyGroupId)
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->get();

        foreach ($manual as $row) {
            $base = $map[$row->student_id] ?? ['s' => 0, 'i' => 0, 'a' => 0];
            $map[$row->student_id] = [
                's' => $row->s ?? $base['s'],
                'i' => $row->i ?? $base['i'],
                'a' => $row->a ?? $base['a'],
            ];
        }

        return $map;
    }
}
