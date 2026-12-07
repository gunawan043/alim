<?php

namespace App\Http\Controllers\Kurikulum;

use App\Support\TransaksiKunci;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AlurTujuanPembelajaran;
use App\Models\CapaianPembelajaran;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Models\SubjectKktp;
use App\Models\TeachingAssignment;
use App\Models\Track;
use App\Models\TujuanPembelajaran;
use App\Services\AcademicPeriodService;
use App\Services\CurriculumProfileService;
use App\Services\KurikulumAccess;
use App\Services\PekanEfektifService;
use App\Services\RaporSubjectOrderService;
use App\Services\SubjectHoursSynchronizer;
use App\Services\SubjectKktpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Hub Kurikulum — menghubungkan tahun ajaran, satuan pendidikan, jenjang,
 * fase, mapel, guru, rombel, beban JP existing, CP, TP, dan ATP.
 *
 * Tidak menyimpan data baru: seluruh angka dibaca dari sumber yang sudah ada
 * (study_groups, grade_level_subjects, teaching_assignments, tujuan_pembelajaran,
 * capaian_pembelajaran, alur_tujuan_pembelajaran) + Pekan Efektif dari Kalender.
 */
class KurikulumController extends Controller
{
    public function __construct(
        private readonly PekanEfektifService $pekanService,
    ) {}

    public function index(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $academicYears = AcademicYear::orderByDesc('start_date')->orderByDesc('created_at')->get();

        // Default TA: TA yang punya penugasan (data operasional) → TA aktif → terbaru.
        $ayWithAssignments = TeachingAssignment::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('status', 'active')
            ->selectRaw('academic_year_id, COUNT(*) as total')
            ->groupBy('academic_year_id')
            ->orderByDesc('total')
            ->pluck('academic_year_id')
            ->first();

        // Default TA: TA AKTIF selalu menjadi default. TA dengan penugasan
        // hanya dipakai sebagai fallback bila tidak ada TA aktif.
        $activeAy = $academicYears->firstWhere('is_active', true)
            ?? ($ayWithAssignments ? $academicYears->firstWhere('id', $ayWithAssignments) : null)
            ?? $academicYears->first();

        $academicYearId = $request->input('academic_year_id', $activeAy?->id);
        $academicYear = $academicYears->firstWhere('id', $academicYearId);
        $activeAcademicYearId = $academicYears->firstWhere('is_active', true)?->id;
        $isArchive = $academicYearId && $activeAcademicYearId
            && (string) $academicYearId !== (string) $activeAcademicYearId;

        $semester = $request->input('semester', $academicYear?->semester === 'genap' ? 'genap' : 'ganjil');
        if (! in_array($semester, ['ganjil', 'genap'], true)) {
            $semester = 'ganjil';
        }

        // Minggu efektif dari Kalender → Pekan Efektif (satu sumber data).
        $ringkasan = ($schoolId && $academicYearId)
            ? $this->pekanService->summary($schoolId, $academicYearId, $semester === 'ganjil' ? 1 : 2)
            : null;
        $mingguEfektif = (int) ($ringkasan['minggu_efektif'] ?? 0);

        $rows = collect();

        // Mapel + tingkat yang benar-benar diampu guru pada periode ini.
        // Null pada authorablePairs berarti editor/tim kurikulum (boleh menyusun semua mapel).
        $access = app(KurikulumAccess::class);
        $teachingAssignments = TeachingAssignment::query()
            ->where('teacher_id', $request->user()->id)
            ->where('status', 'active')
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->with('studyGroup:id,grade_level_id')
            ->get();

        $taughtSubjectIds = $teachingAssignments
            ->pluck('subject_id')
            ->filter()
            ->unique()
            ->values();

        $taughtPairs = $teachingAssignments
            ->map(fn ($assignment) => $assignment->subject_id.'|'.$assignment->studyGroup?->grade_level_id)
            ->filter()
            ->unique()
            ->values();

        $authorablePairs = $access->isKurikulumEditor($request->user())
            ? null
            : $taughtPairs->all();

        $mapelFilter = $request->input('mapel') === 'diampu' ? 'diampu' : 'all';

        // Filter per tingkat (Kelas 1, 2, 3, …) — "Semua Tingkat" bila kosong.
        $gradeLevelId = $request->input('grade_level_id');
        $gradeLevelOptions = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->orderBy('level')
            ->get(['id', 'name']);

        if ($academicYearId) {
            $gradeLevels = GradeLevel::query()
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->when($gradeLevelId, fn ($q) => $q->where('id', $gradeLevelId))
                ->orderBy('level')
                ->get();

            $gradeLevelIds = $gradeLevels->pluck('id');

            $rombelByGrade = StudyGroup::query()
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('academic_year_id', $academicYearId)
                ->get(['grade_level_id'])
                ->groupBy('grade_level_id')
                ->map->count();

            $gradeSubjects = GradeLevelSubject::with('subject')
                ->whereIn('grade_level_id', $gradeLevelIds)
                ->forAcademicYear($academicYearId)
                ->when($mapelFilter === 'diampu', fn ($q) => $q->whereIn('subject_id', $taughtSubjectIds->all() ?: ['-']))
                ->orderByAcademicYearFirst()
                ->get()
                ->groupBy('grade_level_id')
                ->map(function ($rows, $gradeLevelId) use ($mapelFilter, $taughtPairs) {
                    $rows = $rows
                        ->unique(fn ($r) => $r->subject_id.'|'.($r->track ?? ''))
                        ->filter(fn ($r) => $r->is_active);

                    if ($mapelFilter === 'diampu') {
                        $rows = $rows->filter(fn ($r) => $taughtPairs->contains(
                            $r->subject_id.'|'.$gradeLevelId
                        ));
                    }

                    return $rows->values();
                });

            // Peta Kurikulum menampilkan SELURUH struktur jenjang dalam cakupan satuan pendidikan
            // (termasuk mapel yang tidak diampu guru) agar GTK memahami keseluruhan kurikulum.
            // Hak edit TETAP dibatasi: KKTP via $canEditKktp + guard saveKktp;
            // CP/TP/ATP/Perangkat via KurikulumAccess::canManageSubject().

            $subjectIds = $gradeSubjects->flatten()->pluck('subject_id')->filter()->unique()->values()->all();

            // Jumlah guru pengampu per mapel PER SATUAN PENDIDIKAN (tidak menghitung lintas lembaga).
            $teachersBySubjectSchool = TeachingAssignment::query()
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('academic_year_id', $academicYearId)
                ->where('status', 'active')
                ->whereIn('subject_id', $subjectIds)
                ->get(['subject_id', 'school_id', 'teacher_id'])
                ->groupBy(fn ($a) => $a->subject_id.'|'.$a->school_id)
                ->map(fn ($items) => $items->pluck('teacher_id')->unique()->count());

            $cpCounts = CapaianPembelajaran::query()
                ->active()
                ->forSchool($schoolId)
                ->whereIn('subject_id', $subjectIds)
                ->forAcademicYear($academicYearId)
                ->orderByAcademicYearFirst()
                ->get(['subject_id', 'fase', 'elemen', 'academic_year_id'])
                ->unique(fn ($cp) => $cp->subject_id.'|'.$cp->fase.'|'.($cp->elemen ?? ''))
                ->groupBy(fn ($cp) => $cp->subject_id.'|'.$cp->fase)
                ->map->count();

            $tpCounts = TujuanPembelajaran::query()
                ->active()
                ->bySchool($schoolId)
                ->byAcademicYear($academicYearId)
                ->bySemester($semester)
                ->whereIn('subject_id', $subjectIds)
                ->get(['subject_id'])
                ->groupBy('subject_id')
                ->map->count();

            $atpBy = AlurTujuanPembelajaran::query()
                ->bySchool($schoolId)
                ->byAcademicYear($academicYearId)
                ->bySemester($semester)
                ->get()
                ->keyBy(fn ($atp) => $atp->subject_id.'|'.$atp->grade_level_id);

            foreach ($gradeLevels as $grade) {
                $fase = $grade->fase;

                foreach ($gradeSubjects->get($grade->id, collect()) as $gradeSubject) {
                    $subject = $gradeSubject->subject;
                    if (! $subject) {
                        continue;
                    }

                    // JP milik BARIS ini. Satu mapel bisa punya baris berbeda
                    // per jurusan, jadi resolver mapel-tingkat akan menampilkan
                    // JP baris lain — angka baris ini dibaca langsung.
                    $weeklyHours = (int) $gradeSubject->allocation_hours;
                    $atp = $atpBy->get($subject->id.'|'.$grade->id);

                    $rows->push([
                        'grade_level_id' => $grade->id,
                        'grade' => $grade->name,
                        'level' => (int) $grade->level,
                        'fase' => $fase,
                        'subject_id' => $subject->id,
                        'subject' => $subject->name,
                        'weekly_hours' => $weeklyHours,
                        'jp_efektif' => $weeklyHours * $mingguEfektif,
                        'rombel' => (int) ($rombelByGrade[$grade->id] ?? 0),
                        'guru' => (int) ($teachersBySubjectSchool[$subject->id.'|'.$grade->school_id] ?? 0),
                        'cp_count' => $fase ? (int) ($cpCounts[$subject->id.'|'.$fase] ?? 0) : 0,
                        'tp_count' => (int) ($tpCounts[$subject->id] ?? 0),
                        'atp_id' => $atp?->id,
                        'atp_total_jp' => $atp?->total_jp,
                        'atp_status' => $atp?->status,
                        'can_author_atp' => $authorablePairs === null
                            || in_array($subject->id.'|'.$grade->id, $authorablePairs, true),
                        // Pengaturan rapor per tingkat: asal mapel & nomor urut.
                        'subject_source' => $gradeSubject->subject_source,
                        'sort_order' => $gradeSubject->sort_order,
                        'track' => $gradeSubject->track,
                        'structure_id' => $gradeSubject->id,
                        // Pilihan jurusan mengikuti master jurusan sekolah.
                        'school_id' => $grade->school_id,
                        // Kolom jurusan hanya dirender untuk tingkat 11 & 12.
                        'pakai_jurusan' => $grade->raporSubjectsPerStudyGroup(),
                        'is_rapor' => null,
                    ]);
                }
            }
        }

        // ── KKTP per (mapel × tingkat) untuk TA/semester terpilih ──
        $kktpMap = SubjectKktp::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->get(['subject_id', 'grade_level_id', 'kktp_score', 'kkm_score'])
            ->keyBy(fn ($k) => $k->subject_id.'|'.$k->grade_level_id);

        $rows = $rows->map(function ($row) use ($kktpMap) {
            $kktp = $kktpMap->get($row['subject_id'].'|'.$row['grade_level_id']);
            // kkm_score adalah nilai otoritatif; kktp_score adalah mirror lama.
            $row['kktp'] = $kktp?->kktp_score ?? $kktp?->kkm_score;

            return $row;
        });

        // ── Daftar mapel yang dicetak di rapor per TINGKAT ──
        // Belum pernah diatur → semua mapel aktif dianggap masuk rapor.
        $raporOrder = app(RaporSubjectOrderService::class);
        $raporSelected = [];
        foreach ($gradeLevelOptions as $grade) {
            $selected = $raporOrder->reportSubjectIds($schoolId, $academicYearId, $semester, $grade->id);
            $raporSelected[$grade->id] = $selected;
        }

        $rows = $rows->map(function ($row) use ($raporSelected) {
            $selected = $raporSelected[$row['grade_level_id']] ?? null;
            $row['is_rapor'] = $selected === null || in_array($row['subject_id'], $selected, true);

            return $row;
        });

        // Urutkan baris sesuai susunan rapor (nomor urut Peta), per tingkat —
        // sama persis dengan cetakan.
        $raporOrder = app(RaporSubjectOrderService::class);
        $rows = $rows
            ->groupBy('grade_level_id')
            ->flatMap(fn ($gradeRows, $rowGradeId) => $raporOrder->sortSubjects(
                Subject::query()->whereIn('id', $gradeRows->pluck('subject_id'))->get(),
                (string) $rowGradeId,
                $academicYearId,
            )->map(fn (Subject $subject) => $gradeRows->firstWhere('subject_id', $subject->id))->filter()->values())
            ->values();

        // Izin atur KKTP: hanya TU, KSP, dan Waka. Koordinator mapel/tim
        // kurikulum tetap bisa mengatur struktur lain, tetapi tidak angka KKTP.
        $canManageNilaiSettings = \App\Http\Controllers\NilaiKelasController::canManageNilaiSettings((string) $request->user()?->id);
        $canEditKktp = $canManageNilaiSettings;

        // JP adalah struktur operasional, bukan dokumen guru: tim/koordinator
        // kurikulum DAN Kepala/Wakil Satuan Pendidikan boleh mengubahnya.
        $canEditJp = $access->canManageSubjectHours($request->user()) && ! $isArchive;

        // Susunan rapor (urutan, Pondok/Dinas, mapel yang dicetak) disimpan pada
        // Peta dan berlaku untuk semua rombel di tingkat itu. Tim kurikulum —
        // termasuk Wakil Kepala yang menjadi pengawas kurikulum — yang
        // menetapkannya, dan hanya pada TA yang belum dikunci.
        $canEditRapor = $access->isKurikulumTeam($request->user()) && ! $isArchive;

        // ── Total JP per tingkat (struktur periode terpilih, bukan baris tampil) ──
        $jpTotals = GradeLevelSubject::query()
            ->when($schoolId, fn ($q) => $q->whereHas('gradeLevel', fn ($g) => $g->where('school_id', $schoolId)))
            ->forAcademicYear($academicYearId)
            ->orderByAcademicYearFirst()
            ->get(['grade_level_id', 'subject_id', 'track', 'allocation_hours', 'academic_year_id', 'is_active'])
            ->groupBy('grade_level_id')
            ->map(fn ($items) => $items
                ->unique(fn ($r) => $r->subject_id.'|'.($r->track ?? ''))
                ->filter(fn ($r) => $r->is_active)
                ->sum('allocation_hours'));

        $jpSummary = $gradeLevelOptions->map(fn ($g) => [
            'name' => $g->name,
            'total' => (float) ($jpTotals[$g->id] ?? 0),
        ])->values();

        // Mapel aktif di rombel yang belum punya baris Peta: tidak tercetak di
        // rapor dan tidak punya nomor urut. Ditampilkan sebagai peringatan agar
        // barisnya dilengkapi di Peta.
        $mapelTanpaPeta = $gradeLevelOptions
            ->map(fn ($g) => [
                'grade' => $g->name,
                'subjects' => $raporOrder->subjectsMissingFromPeta($g->id, $academicYearId, $semester)->pluck('name')->all(),
            ])
            ->filter(fn ($row) => $row['subjects'] !== [])
            ->values();

        // Izin menyiapkan Peta TA baru: editor kurikulum (tim/koordinator kurikulum, super admin).
        $canPrepare = $access->isKurikulumEditor($request->user());
        $canManageProfile = app(KurikulumAccess::class)->isKurikulumTeam($request->user());

        $curriculumUpdates = (array) config('curriculum_updates.items', []);
        $curriculumUpdatesAt = (string) config('curriculum_updates.updated_at', '');

        $profileService = app(CurriculumProfileService::class);
        $curriculumProfile = $profileService->resolve($schoolId, $academicYearId);
        $curriculumLabels = $profileService->labels($curriculumProfile);

        return view('kurikulum.index', compact(
            'userId',
            'academicYears',
            'academicYearId',
            'semester',
            'mingguEfektif',
            'ringkasan',
            'rows',
            'gradeLevelOptions',
            'gradeLevelId',
            'canEditKktp',
            'canEditJp',
            'canEditRapor',
            'canManageNilaiSettings',
            'canPrepare',
            'taughtSubjectIds',
            'taughtPairs',
            'mapelFilter',
            'canManageProfile',
            'curriculumUpdates',
            'curriculumUpdatesAt',
            'isArchive',
            'activeAcademicYearId',
            'jpSummary',
            'curriculumProfile',
            'curriculumLabels',
            'mapelTanpaPeta'
        ));
    }

    /**
     * ARSIP PETA KURIKULUM: siapkan Peta Kurikulum tahun ajaran tujuan dengan
     * menyalin struktur (mapel × tingkat + JP) dan KKTP dari TA sumber.
     * Idempoten — baris yang sudah ada pada TA tujuan tidak ditimpa, dan
     * TA sumber tidak pernah diubah sehingga arsip lama tetap utuh.
     */
    public function siapkan(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $user = $request->user();

        abort_unless(
            app(KurikulumAccess::class)->isKurikulumEditor($user),
            403,
            'Hanya tim kurikulum yang dapat menyiapkan Peta Kurikulum tahun ajaran baru.'
        );

        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'source_academic_year_id' => 'required|exists:academic_years,id|different:academic_year_id',
        ]);

        app(AcademicPeriodService::class)->assertNotLocked($data['academic_year_id'], 'Peta Kurikulum');

        $targetAyId = $data['academic_year_id'];
        $sourceAyId = $data['source_academic_year_id'];

        $createdStructure = 0;
        $createdKktp = 0;
        $createdCp = 0;

        TransaksiKunci::jalankan(function () use ($schoolId, $targetAyId, $sourceAyId, $user, &$createdStructure, &$createdKktp, &$createdCp) {
            $sourceRows = GradeLevelSubject::query()
                ->when($schoolId, fn ($q) => $q->whereHas('gradeLevel', fn ($g) => $g->where('school_id', $schoolId)))
                ->where('is_active', true)
                ->forAcademicYear($sourceAyId)
                ->orderByAcademicYearFirst()
                ->get()
                ->unique(fn ($row) => $row->structureKey());

            foreach ($sourceRows as $row) {
                $exists = GradeLevelSubject::query()
                    ->where('grade_level_id', $row->grade_level_id)
                    ->where('subject_id', $row->subject_id)
                    ->when($row->track === null, fn ($q) => $q->whereNull('track'), fn ($q) => $q->where('track', $row->track))
                    ->where('academic_year_id', $targetAyId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                GradeLevelSubject::create([
                    'academic_year_id' => $targetAyId,
                    'grade_level_id' => $row->grade_level_id,
                    'subject_id' => $row->subject_id,
                    'allocation_hours' => $row->allocation_hours,
                    'track' => $row->track,
                    'is_active' => true,
                ]);

                $createdStructure++;
            }

            $kktpRows = SubjectKktp::query()
                ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
                ->where('academic_year_id', $sourceAyId)
                ->get();

            foreach ($kktpRows as $kktp) {
                $exists = SubjectKktp::query()
                    ->where('subject_id', $kktp->subject_id)
                    ->where('grade_level_id', $kktp->grade_level_id)
                    ->where('academic_year_id', $targetAyId)
                    ->where('semester', $kktp->semester)
                    ->exists();

                if ($exists) {
                    continue;
                }

                SubjectKktp::create([
                    'subject_id' => $kktp->subject_id,
                    'school_id' => $kktp->school_id,
                    'grade_level_id' => $kktp->grade_level_id,
                    'academic_year_id' => $targetAyId,
                    'semester' => $kktp->semester,
                    'kktp_score' => $kktp->kktp_score,
                    'kkm_score' => $kktp->kkm_score,
                    'notes' => $kktp->notes,
                    'created_by' => $user?->id,
                ]);

                $createdKktp++;
            }

            // CP juga ber-versi periode: salin CP efektif TA sumber ke TA tujuan.
            $cpRows = CapaianPembelajaran::query()
                ->active()
                ->forSchool($schoolId)
                ->forAcademicYear($sourceAyId)
                ->orderByAcademicYearFirst()
                ->get()
                ->unique(fn ($cp) => $cp->subject_id.'|'.$cp->fase.'|'.($cp->elemen ?? ''));

            foreach ($cpRows as $cp) {
                $exists = CapaianPembelajaran::query()
                    ->where('subject_id', $cp->subject_id)
                    ->where('fase', $cp->fase)
                    ->when($cp->elemen === null, fn ($q) => $q->whereNull('elemen'), fn ($q) => $q->where('elemen', $cp->elemen))
                    ->where('academic_year_id', $targetAyId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                CapaianPembelajaran::create([
                    'school_id' => $cp->school_id,
                    'subject_id' => $cp->subject_id,
                    'academic_year_id' => $targetAyId,
                    'fase' => $cp->fase,
                    'elemen' => $cp->elemen,
                    'deskripsi' => $cp->deskripsi,
                    'urutan' => $cp->urutan,
                    'is_active' => true,
                    'created_by' => $user?->id,
                ]);

                $createdCp++;
            }
        });

        $targetAy = AcademicYear::find($targetAyId);

        return back()->with(
            'success',
            "Peta Kurikulum {$targetAy?->name} disiapkan: {$createdStructure} baris struktur, {$createdKktp} KKTP, dan {$createdCp} CP disalin (TA sumber tidak diubah)."
        );
    }

    /**
     * Simpan JP per (mapel × tingkat) langsung dari Peta Kurikulum.
     *
     * Ini pintu utama pengaturan JP: cukup satu mapel dengan JP berbeda per
     * tingkat (mis. Bahasa Indonesia 4 JP di kelas 7, 3 JP di kelas 8) tanpa
     * perlu menggandakan mapel.
     *
     * Setiap nilai disebarkan lewat SubjectHoursSynchronizer sehingga JP
     * rombel dan pembagian tugas guru ikut menyesuaikan.
     *
     * Format: jp[grade_level_id][subject_id] = jumlah JP per minggu.
     */
    public function saveJp(Request $request, string $userId)
    {
        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'jp' => 'required|array',
            'jp.*' => 'array',
            'jp.*.*' => 'nullable|integer|min:0|max:40',
            // Kunci per baris Peta (mapel × tingkat × jurusan). Dipakai bila
            // satu mapel punya baris berbeda untuk tiap jurusan.
            'jp_struktur' => 'nullable|array',
            'jp_struktur.*' => 'nullable|integer|min:0|max:40',
        ]);

        $pendidikan = $this->simpanJp(
            $request,
            $request->attributes->get('schoolContextId'),
            $request->user(),
            $data['academic_year_id'],
            $data['jp'],
            $data['jp_struktur'] ?? [],
        );

        $pesan = "JP tersimpan ({$pendidikan['diubah']} mapel-tingkat).";
        if ($pendidikan['rombel'] > 0 || $pendidikan['guru'] > 0) {
            $pesan .= " Tersinkron ke {$pendidikan['rombel']} rombel dan {$pendidikan['guru']} penugasan guru.";
        }

        return back()->with('success', $pesan);
    }

    /**
     * Simpan KKTP (Kriteria Ketercapaian) langsung dari Peta Kurikulum.
     * Format: kktp[grade_level_id][subject_id] = nilai 0-100 (kosong = hapus).
     */
    public function saveKktp(Request $request, string $userId)
    {
        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester' => 'required|in:ganjil,genap',
            'kktp' => 'nullable|array',
            'kktp.*' => 'nullable|array',
            'kktp.*.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $hasil = $this->simpanKktp(
            $request,
            $request->attributes->get('schoolContextId'),
            $request->user(),
            $data['academic_year_id'],
            $data['semester'],
            $data['kktp'] ?? [],
        );

        $pesan = "KKTP tersimpan ({$hasil['saved']} mapel-tingkat) dan berlaku untuk semua rombel di tingkat tersebut.";
        if ($hasil['books'] > 0) {
            $pesan .= " {$hasil['books']} buku nilai diselaraskan.";
        }

        return back()->with('success', $pesan);
    }

    /**
     * Simpan pengaturan rapor per tingkat dari Peta Kurikulum:
     * urutan cetak, asal mapel, dan mapel mana yang masuk rapor.
     *
     * Format:
     *   struktur[grade_level_id][subject_id][urutan] = nomor urut
     *   struktur[grade_level_id][subject_id][sumber] = pondok|pondok_dinas|dinas
     *   struktur[grade_level_id][subject_id][rapor]  = 1|0
     */
    public function saveStruktur(Request $request, string $userId)
    {
        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester' => 'required|in:ganjil,genap',
            'struktur' => 'nullable|array',
            'struktur.*' => 'array',
            'struktur.*.*' => 'array',
            'struktur.*.*.urutan' => 'nullable|integer|min:-99|max:999',
            'struktur.*.*.sumber' => 'nullable|in:'.implode(',', array_keys(GradeLevelSubject::SOURCE_OPTIONS)),
            'struktur.*.*.rapor' => 'nullable|in:0,1',
        ]);

        $diubah = $this->simpanStruktur(
            $request,
            $request->attributes->get('schoolContextId'),
            $request->user(),
            $data['academic_year_id'],
            $data['semester'],
            $data['struktur'] ?? [],
        );

        return back()->with(
            'success',
            "Pengaturan rapor tersimpan ({$diubah} mapel-tingkat). Rapor semua rombel pada tingkat itu mengikuti urutan ini."
        );
    }

    /**
     * Simpan SELURUH pengaturan Peta Kurikulum sekaligus: JP, urutan, asal
     * mapel (Pondok/Dinas), dan N-KKTP — satu tombol untuk semua kolom.
     *
     * Setiap bagian hanya diproses bila pengguna berwenang atasnya, sehingga
     * Wakil Kepala tanpa hak KKTP tetap bisa menyimpan JP dan susunan rapor.
     */
    public function savePeta(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $user = $request->user();

        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester' => 'required|in:ganjil,genap',
            'jp' => 'nullable|array',
            'jp.*' => 'array',
            'jp.*.*' => 'nullable|integer|min:0|max:40',
            'jp_struktur' => 'nullable|array',
            'jp_struktur.*' => 'nullable|integer|min:0|max:40',
            'struktur' => 'nullable|array',
            'struktur.*' => 'array',
            'struktur.*.*' => 'array',
            'struktur.*.*.urutan' => 'nullable|integer|min:-99|max:999',
            'struktur.*.*.sumber' => 'nullable|in:'.implode(',', array_keys(GradeLevelSubject::SOURCE_OPTIONS)),
            'struktur.*.*.rapor' => 'nullable|in:0,1',
            'kktp' => 'nullable|array',
            'kktp.*' => 'nullable|array',
            'kktp.*.*' => 'nullable|numeric|min:0|max:100',
        ]);

        app(AcademicPeriodService::class)->assertNotLocked($data['academic_year_id'], 'Peta Kurikulum');

        $pesan = [];

        if (($data['jp'] ?? []) !== [] || ($data['jp_struktur'] ?? []) !== []) {
            $jp = $this->simpanJp(
                $request,
                $schoolId,
                $user,
                $data['academic_year_id'],
                $data['jp'] ?? [],
                $data['jp_struktur'] ?? [],
            );
            $pesan[] = "JP {$jp['diubah']} mapel-tingkat";
        }

        if (($data['struktur'] ?? []) !== []) {
            $pesan[] = 'susunan rapor '.$this->simpanStruktur(
                $request,
                $schoolId,
                $user,
                $data['academic_year_id'],
                $data['semester'],
                $data['struktur'],
            ).' mapel-tingkat';
        }

        if (($data['kktp'] ?? []) !== []) {
            $kktp = $this->simpanKktp(
                $request,
                $schoolId,
                $user,
                $data['academic_year_id'],
                $data['semester'],
                $data['kktp'],
            );
            $pesan[] = "N-KKTP {$kktp['saved']} mapel-tingkat";
        }

        return back()->with(
            'success',
            $pesan === []
                ? 'Tidak ada perubahan untuk disimpan.'
                : 'Peta Kurikulum tersimpan: '.implode(', ', $pesan).'.'
        );
    }

    /**
     * Tetapkan jurusan penerima satu baris mapel Peta Kurikulum.
     *
     * "Semua" pada baris yang satu tingkatnya sudah punya baris jurusan lain
     * untuk mapel yang sama berarti "jurusan yang belum punya baris sendiri":
     * satu baris tidak boleh diterima semua rombel sekaligus, karena JP-nya
     * akan bentrok dengan JP jurusan. Baris itu dipecah menjadi satu baris per
     * jurusan yang tersisa, memakai JP baris asal. Selama masih ada jurusan
     * yang belum diatur, perpindahan ditolak dengan penjelasan jurusan mana.
     *
     * Kosong = mapel umum (semua rombel). Nilai jurusan = hanya rombel dengan
     * jurusan itu yang menerima mapel, baik di buku nilai, jadwal, maupun
     * rapor. Mapel yang dilepas dari sebuah rombel dinonaktifkan di rombel itu
     * saja — nilai dan riwayat yang sudah ada tidak dihapus.
     */
    public function saveTrack(Request $request, string $userId)
    {
        $user = $request->user();

        abort_unless(
            app(KurikulumAccess::class)->isKurikulumTeam($user),
            403,
            'Hanya tim kurikulum (termasuk Waka/Kepala) yang dapat mengatur jurusan mapel.'
        );

        $data = $request->validate([
            'structure_id' => 'required|exists:grade_level_subjects,id',
            'track' => 'nullable|string|max:40',
        ]);

        $row = GradeLevelSubject::with('gradeLevel')->findOrFail($data['structure_id']);
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId && $row->gradeLevel?->school_id !== $schoolId) {
            abort(403, 'Mapel ini bukan milik satuan pendidikan Anda.');
        }

        app(AcademicPeriodService::class)->assertNotLocked($row->academic_year_id, 'Peta Kurikulum');

        // Penjurusan hanya berlaku untuk Kelas 11 & 12.
        abort_unless(
            $row->gradeLevel && $row->gradeLevel->raporSubjectsPerStudyGroup(),
            422,
            'Jurusan hanya berlaku untuk Kelas 11 dan 12.'
        );

        $track = filled($data['track'] ?? null) ? Track::normalizeCode($data['track']) : null;

        // Jurusan mapel harus terdaftar pada master jurusan sekolah —
        // mapel bertanda jurusan tak terdaftar tidak akan sampai ke rombel.
        if ($track !== null) {
            $terdaftar = Track::query()
                ->where('school_id', $row->gradeLevel->school_id)
                ->where('code', $track)
                ->exists();

            abort_unless(
                $terdaftar,
                422,
                'Jurusan ini belum terdaftar. Tambahkan dulu pada Daftar Jurusan di halaman Rombongan Belajar.'
            );
        }

        $row->forceFill(['track' => $track])->save();

        // Urutan rapor milik MAPEL: semua baris jurusannya ikut.
        $this->samakanUrutanBaris($row);

        $label = $track
            ? (Track::labelMap($row->gradeLevel?->school_id)[$track] ?? strtoupper($track))
            : 'semua rombel';

        // Jurusan pada tingkat ini dari master sekolah (yang dipakai kolom
        // Jurusan pada Peta). Satu JP per jurusan, disimpan pada satu baris:
        // baris umum ("Semua") mengisi jurusan yang belum punya baris sendiri.
        $jurusanTingkat = Track::forSchool($row->gradeLevel?->school_id)
            ->map(fn (Track $t) => $t->code);

        $rombelTingkat = StudyGroup::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('is_active', true)
            ->when($row->academic_year_id, fn ($q) => $q->where('academic_year_id', $row->academic_year_id))
            ->get();

        $rombelJurusan = $track
            ? $rombelTingkat->filter(fn (StudyGroup $g) => strtolower(trim((string) $g->peminatan)) === $track)->count()
            : null;

        // Jurusan yang sudah punya baris sendiri (selain baris ini).
        $barisLain = GradeLevelSubject::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('subject_id', $row->subject_id)
            ->forAcademicYear($row->academic_year_id)
            ->orderByAcademicYearFirst()
            ->get()
            ->reject(fn (GradeLevelSubject $r) => $r->id === $row->id);

        $sudahAda = $barisLain
            ->pluck('track')
            ->filter()
            ->map(fn ($t) => strtolower((string) $t))
            ->unique();

        $provisioner = app(\App\Services\Academic\RombelSubjectProvisioner::class);

        $pesan = "Jurusan mapel tersimpan: berlaku untuk {$label}.";

        // Mapel yang sudah dipecah per jurusan tidak boleh punya baris yang
        // diterima semua rombel: JP-nya akan bentrok dengan JP jurusan.
        if ($track === null && $jurusanTingkat->isNotEmpty()) {
            $sisa = $jurusanTingkat->diff($sudahAda)->values();

            if ($sisa->isEmpty()) {
                return $this->tolakJurusan(
                    $request,
                    'Mapel ini sudah punya baris JP untuk setiap jurusan. '
                    .'Ubah kotak JP pada baris jurusan yang ingin diganti angkanya.',
                    409
                );
            }

            // Baris ini menjadi baris jurusan pertama; mapel dipecah, karena
            // JP satu untuk semua rombel akan bentrok dengan JP jurusan.
            $track = (string) $sisa->first();
            $row->forceFill(['track' => $track])->save();

            [$jumlahRombel, $dilepas] = $this->aktifkanSesuaiJurusan($row);
            $provisioner->provisionGradeLevelRow($row);

            $pesan = 'Mapel dipecah: baris ini menjadi jurusan '
                .(Track::labelMap($row->gradeLevel?->school_id)[$track] ?? strtoupper($track))
                ." ({$jumlahRombel} rombel, {$dilepas} dilepas).";
        }

        // Jurusan yang dipilih pada baris umum "memecah" mapel: sisa jurusan
        // yang belum punya baris dibuatkan baris sendiri dengan JP yang sama,
        // bukan ditinggal tanpa JP.
        if ($track !== null && $barisLain->isEmpty() && $jurusanTingkat->count() > 1) {
            $dibuat = [];

            foreach ($jurusanTingkat->diff($sudahAda)->diff([$track]) as $kode) {
                $baru = GradeLevelSubject::create([
                    'academic_year_id' => $row->academic_year_id,
                    'grade_level_id' => $row->grade_level_id,
                    'subject_id' => $row->subject_id,
                    'allocation_hours' => $row->allocation_hours,
                    'track' => $kode,
                    'is_active' => true,
                    'sort_order' => $row->sort_order,
                    'subject_source' => $row->subject_source,
                    'bobot' => $row->bobot,
                ]);

                $this->samakanUrutanBaris($baru);
                $this->aktifkanSesuaiJurusan($baru);
                $this->sebarJamKeRombel($baru, $provisioner);
                $dibuat[] = Track::labelMap($row->gradeLevel?->school_id)[$kode] ?? strtoupper($kode);
            }

            if ($dibuat !== []) {
                $pesan .= ' Mapel juga dipecah menjadi baris JP sendiri untuk jurusan '.implode(', ', $dibuat)
                    .' — atur JP tiap baris sesuai matriks.';
            }
        }

        if ($track !== null) {
            $this->aktifkanSesuaiJurusan($row);
            $this->sebarJamKeRombel($row, $provisioner);
        }

        if ($track && $rombelJurusan === 0) {
            $pesan .= " Belum ada rombel berjurusan {$label} pada periode ini, jadi baris ini belum diterima rombel mana pun. "
                .'Tetapkan jurusan rombel di halaman Rombongan Belajar.';
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $pesan]);
        }

        return back()->with($track && $rombelJurusan === 0 ? 'warning' : 'success', $pesan);
    }

    /**
     * Pastikan jadwal setiap rombel memuat mapel baris ini, lalu samakan
     * JP-nya dengan baris Peta. Tanpa langkah ini rombel yang baru menerima
     * mapel (mis. setelah dipecah per jurusan) tidak punya baris jadwal dan
     * SK akan menampilkan angka bawaan.
     */
    private function sebarJamKeRombel(GradeLevelSubject $row, \App\Services\Academic\RombelSubjectProvisioner $provisioner): void
    {
        $academicYearId = $row->academic_year_id;

        $groups = StudyGroup::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('is_active', true)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->get();

        $perluProvision = false;

        foreach ($groups as $group) {
            if (! $provisioner->appliesTo($row, $group)) {
                continue;
            }

            $ada = \App\Models\StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('subject_id', $row->subject_id)
                ->where('is_active', true)
                ->exists();

            if (! $ada) {
                $perluProvision = true;
                break;
            }
        }

        if ($perluProvision) {
            $provisioner->provisionGradeLevelRow($row);
        }

        $provisioner->sebarJam($row);
    }

    /**
     * Samakan nomor urut rapor semua baris satu mapel pada satu tingkat.
     *
     * Urutan rapor milik MAPEL, bukan jurusan: baris IPA dan baris Bahasa
     * untuk mapel yang sama harus duduk pada posisi yang sama.
     */
    private function samakanUrutanBaris(GradeLevelSubject $row): void
    {
        $nomor = $row->sort_order
            ?? GradeLevelSubject::query()
                ->where('grade_level_id', $row->grade_level_id)
                ->where('subject_id', $row->subject_id)
                ->whereKeyNot($row->id)
                ->whereNotNull('sort_order')
                ->value('sort_order');

        if ($nomor === null) {
            return;
        }

        GradeLevelSubject::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('subject_id', $row->subject_id)
            ->forAcademicYear($row->academic_year_id)
            ->where(fn ($q) => $q->whereNull('sort_order')->orWhere('sort_order', '!=', $nomor))
            ->update(['sort_order' => $nomor]);
    }

    /**
     * Jawaban penolakan perpindahan jurusan: JSON untuk fetch, atau kembali
     * dengan pesan error bila formulir biasa.
     */
    private function tolakJurusan(Request $request, string $pesan, int $status)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $pesan], $status);
        }

        return back()->with('error', $pesan);
    }

    /**
     * Samakan status mapel rombel dengan jurusan baris Peta: rombel yang
     * menerima baris ini diaktifkan, yang tidak lagi menerima dinonaktifkan.
     * Nilai dan riwayat yang sudah ada tidak dihapus.
     */
    private function aktifkanSesuaiJurusan(GradeLevelSubject $row): array
    {
        $provisioner = app(\App\Services\Academic\RombelSubjectProvisioner::class);
        $diterima = 0;
        $dilepas = 0;

        $groups = StudyGroup::query()
            ->where('grade_level_id', $row->grade_level_id)
            ->where('is_active', true)
            ->when($row->academic_year_id, fn ($q) => $q->where('academic_year_id', $row->academic_year_id))
            ->get();

        foreach ($groups as $group) {
            $subject = \App\Models\StudyGroupSubject::query()
                ->where('study_group_id', $group->id)
                ->where('subject_id', $row->subject_id)
                ->first();

            if ($provisioner->appliesTo($row, $group)) {
                $diterima++;
                if ($subject && ! $subject->is_active) {
                    $subject->forceFill(['is_active' => true])->save();
                }

                continue;
            }

            if ($subject && $subject->is_active) {
                $subject->forceFill(['is_active' => false])->save();
                // Buku nilai TIDAK disembunyikan: guru tetap dapat membuka
                // nilainya walau mapel keluar dari Peta/jadwal rombel.
                \App\Models\TeacherAdminBook::query()
                    ->where('study_group_id', $group->id)
                    ->where('subject_id', $row->subject_id)
                    ->update(['is_active' => false]);
                $dilepas++;
            }
        }

        return [$diterima, $dilepas];
    }

    /**
     * Naikkan/turunkan satu mapel dalam susunan rapor satu tingkat.
     *
     * Urutan rapor = satu daftar bernomor per tingkat: mapel nomor 1 dicetak
     * paling atas. Panah ▲ = pindah satu langkah ke atas; bila mapel sudah
     * bernomor 1 ia otomatis jadi lebih atas lagi (0, -1, …). Panah ▼ = satu
     * langkah ke bawah (nomor bertambah). Tidak ada batas atas/bawah, jadi
     * mapel yang nomornya masih kosong tetap bisa dinaikkan/diturunkan.
     *
     * Mapel yang tergeser (yang tadi menempati posisi tujuan) ikut diturunkan/
     * dinaikkan satu langkah agar tidak terjadi nomor kembar.
     */
    public function moveStruktur(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        $user = $request->user();

        abort_unless(
            \App\Http\Controllers\NilaiKelasController::canManageNilaiSettings((string) $user?->id),
            403,
            'Nomor urut rapor hanya dapat diatur oleh TU, KSP, atau Waka.'
        );

        $data = $request->validate([
            'academic_year_id' => 'required|exists:academic_years,id',
            'semester' => 'required|in:ganjil,genap',
            'grade_level_id' => 'required|exists:grade_levels,id',
            'structure_id' => 'nullable|exists:grade_level_subjects,id',
            'subject_id' => 'required|exists:subjects,id',
            'direction' => 'required|in:up,down',
            'semester' => 'nullable|in:ganjil,genap',
        ]);

        $semester = $data['semester'] ?? 'ganjil';

        app(AcademicPeriodService::class)->assertNotLocked($data['academic_year_id'], 'Susunan Rapor Peta Kurikulum');

        $gradeLevel = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->findOrFail($data['grade_level_id']);

        $structures = GradeLevelSubject::query()
            ->where('grade_level_id', $gradeLevel->id)
            ->forAcademicYear($data['academic_year_id'])
            ->orderByAcademicYearFirst()
            ->get()
            ->unique('subject_id')
            ->filter(fn ($row) => $row->is_active)
            ->values();

        $orderService = app(RaporSubjectOrderService::class);

        /** @var \Illuminate\Support\Collection<int, Subject> $sorted */
        $sorted = $orderService->sortSubjects(
            Subject::query()->whereIn('id', $structures->pluck('subject_id'))->get(),
            $gradeLevel->id,
            $data['academic_year_id'],
        );

        $index = $sorted->search(fn (Subject $s) => (string) $s->id === (string) $data['subject_id']);
        abort_if($index === false, 404, 'Mapel ini tidak ada pada struktur tingkat tersebut.');

        $structuresBySubject = $structures->keyBy('subject_id');
        $moving = $structuresBySubject->get($data['subject_id']);
        abort_if(! $moving, 404, 'Mapel ini tidak ada pada struktur tingkat tersebut.');

        // Tukar posisi: daftar yang tampil (sudah urut nomor) dinomori ulang
        // rapat 1..n menurut posisi setelah mapel digeser satu langkah.
        // Menomori ulang seluruh daftar — bukan menukar nomor lama — membuat
        // panah tetap bergerak tepat satu langkah walau ada nomor kembar atau
        // kosong, dan nomor kembar ikut dirapikan sekaligus.
        $reordered = $sorted->values()->all();
        $start = 1;

        if ($data['direction'] === 'up' && $index === 0) {
            // Sudah teratas: tetap bergerak ke atas dengan menurunkan nomornya
            // satu langkah (tidak ada mapel di atasnya untuk ditukar).
            $start = 0;
        } elseif ($data['direction'] === 'up') {
            [$reordered[$index], $reordered[$index - 1]] = [$reordered[$index - 1], $reordered[$index]];
        } elseif (isset($reordered[$index + 1])) {
            [$reordered[$index], $reordered[$index + 1]] = [$reordered[$index + 1], $reordered[$index]];
        }

        foreach ($reordered as $position => $subject) {
            $nomor = $position + $start;

            // Urutan rapor milik MAPEL, jadi semua baris jurusannya ikut bergeser.
            GradeLevelSubject::query()
                ->where('grade_level_id', $gradeLevel->id)
                ->where('subject_id', $subject->id)
                ->forAcademicYear($data['academic_year_id'])
                ->update(['sort_order' => $nomor]);
        }

        // Bila daftar mapel rapor tingkat belum pernah diatur, tetapkan seluruh
        // mapel dengan susunan baru agar cetakan langsung mengikutinya.
        if ($orderService->reportSubjectIds($schoolId, $data['academic_year_id'], $semester, $gradeLevel->id) === null) {
            $ids = $orderService
                ->sortSubjects(
                    Subject::query()->whereIn('id', $structures->pluck('subject_id'))->get(),
                    $gradeLevel->id,
                    $data['academic_year_id'],
                )
                ->pluck('id')
                ->all();

            $orderService->saveReportSubjects(
                $schoolId,
                $data['academic_year_id'],
                $semester,
                $gradeLevel->id,
                $ids,
            );
        }

        // Panah dipanggil lewat fetch(): kembalikan susunan terbaru agar baris
        // di layar langsung berpindah tanpa memuat ulang halaman.
        if ($request->expectsJson()) {
            return response()->json($this->urutanTingkat($schoolId, $gradeLevel->id, $data['academic_year_id'], $semester));
        }

        // Tanpa flash: panah dipakai berulang, dan tabel sudah langsung
        // menunjukkan urutan baru sehingga modal "Berhasil" hanya mengganggu.
        return back();
    }

    /**
     * Susunan rapor satu tingkat untuk konsumsi layar: ID mapel yang masuk
     * rapor (urutan cetak) beserta nomor urutnya masing-masing.
     *
     * @return array{subjects: array<int, array{id: string, sort_order: int|null}>, report_ids: array<int, string>|null}
     */
    private function urutanTingkat(?string $schoolId, string $gradeLevelId, string $academicYearId, string $semester): array
    {
        $orderService = app(RaporSubjectOrderService::class);

        $structures = GradeLevelSubject::query()
            ->where('grade_level_id', $gradeLevelId)
            ->forAcademicYear($academicYearId)
            ->orderByAcademicYearFirst()
            ->get()
            ->unique('subject_id');

        $sorted = $orderService->sortSubjects(
            Subject::query()->whereIn('id', $structures->pluck('subject_id'))->get(),
            $gradeLevelId,
            $academicYearId,
        );

        return [
            'subjects' => $sorted->map(fn (Subject $subject) => [
                'id' => $subject->id,
                'sort_order' => $structures->firstWhere('subject_id', $subject->id)?->sort_order,
            ])->values()->all(),
            'report_ids' => $orderService->reportSubjectIds($schoolId, $academicYearId, $semester, $gradeLevelId),
        ];
    }

    /**
     * Inti penyimpanan JP: satu nilai per (mapel × tingkat), disebar ke rombel
     * dan penugasan guru lewat SubjectHoursSynchronizer.
     *
     * @param  array<string, array<string, int|string|null>>  $jp
     * @return array{diubah: int, rombel: int, guru: int}
     */
    private function simpanJp(
        Request $request,
        ?string $schoolId,
        $user,
        string $academicYearId,
        array $jp,
        array $jpStruktur = [],
    ): array {
        abort_unless(
            app(KurikulumAccess::class)->canManageSubjectHours($user),
            403,
            'Anda tidak berwenang mengatur JP Peta Kurikulum.'
        );

        // Hanya tingkat milik satuan pendidikan ini yang boleh diubah.
        $gradeLevelIds = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereIn('id', array_merge(array_keys($jp), $this->gradeLevelIdsDariStruktur($jpStruktur)))
            ->pluck('id')
            ->all();

        abort_if($gradeLevelIds === [], 403, 'Tingkat yang dikirim bukan milik satuan pendidikan Anda.');

        $subjectIds = Subject::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->pluck('id')
            ->all();

        $synchronizer = app(SubjectHoursSynchronizer::class);
        $diubah = 0;
        $rombel = 0;
        $guru = 0;

        // Baris yang dikirim lewat id: setiap baris jurusan disimpan sendiri,
        // sehingga JP jurusan IPA dan Bahasa tidak saling menimpa.
        $viaStruktur = $this->simpanJpPerStruktur($jpStruktur, $academicYearId, $subjectIds, $gradeLevelIds, $synchronizer);
        $diubah += $viaStruktur['diubah'];
        $rombel += $viaStruktur['rombel'];
        $guru += $viaStruktur['guru'];

        foreach ($jp as $gradeLevelId => $subjects) {
            if (! in_array($gradeLevelId, $gradeLevelIds, true)) {
                continue;
            }

            foreach ((array) $subjects as $subjectId => $hours) {
                if (! in_array($subjectId, $subjectIds, true)) {
                    continue;
                }

                $hasil = $synchronizer->applyGradeLevelHours(
                    $subjectId,
                    $gradeLevelId,
                    $academicYearId,
                    (int) $hours,
                );

                $diubah++;
                $rombel += $hasil['rombel'];
                $guru += $hasil['guru'];
            }
        }

        return ['diubah' => $diubah, 'rombel' => $rombel, 'guru' => $guru];
    }

    /**
     * Simpan JP per BARIS Peta (mapel × tingkat × jurusan).
     *
     * @param  array<string, int|string|null>  $jpStruktur
     * @param  array<int, string>  $subjectIds
     * @param  array<int, string>  $gradeLevelIds
     * @return array{diubah: int, rombel: int, guru: int, structure_ids: array<int, string>}
     */
    private function simpanJpPerStruktur(
        array $jpStruktur,
        string $academicYearId,
        array $subjectIds,
        array $gradeLevelIds,
        SubjectHoursSynchronizer $synchronizer,
    ): array {
        $hasil = ['diubah' => 0, 'rombel' => 0, 'guru' => 0, 'structure_ids' => []];

        if ($jpStruktur === []) {
            return $hasil;
        }

        try {
            $rows = GradeLevelSubject::query()
                ->whereIn('id', array_keys($jpStruktur))
                ->get();

            foreach ($rows as $row) {
                $hours = $jpStruktur[$row->id] ?? null;

                if ($hours === null || $hours === '') {
                    continue;
                }

                if (! in_array($row->grade_level_id, $gradeLevelIds, true)
                    || ! in_array($row->subject_id, $subjectIds, true)) {
                    continue;
                }

                $sebar = $synchronizer->applyStructureHours($row->id, (int) $hours);

                $hasil['diubah']++;
                $hasil['rombel'] += $sebar['rombel'];
                $hasil['guru'] += $sebar['guru'];
                $hasil['structure_ids'][] = $row->id;
            }
        } catch (\Throwable $e) {
            report($e);
            throw $e;
        }

        return $hasil;
    }

    /**
     * Id tingkat yang disebut pada kunci per baris.
     *
     * Kunci normal adalah id baris Peta; kunci "tingkat|mapel|jurusan" tetap
     * diterima untuk klien lama.
     *
     * @param  array<string, int|string|null>  $jpStruktur
     * @return array<int, string>
     */
    private function gradeLevelIdsDariStruktur(array $jpStruktur): array
    {
        if ($jpStruktur === []) {
            return [];
        }

        $keys = array_map('strval', array_keys($jpStruktur));

        $ids = array_values(array_filter(
            GradeLevelSubject::query()->whereIn('id', $keys)->pluck('grade_level_id')->all()
        ));

        $dariKunci = collect($keys)
            ->map(fn ($key) => explode('|', $key))
            ->filter(fn ($parts) => count($parts) === 3)
            ->map(fn ($parts) => $parts[1])
            ->all();

        return array_values(array_unique(array_merge($ids, $dariKunci)));
    }

    /**
     * Inti penyimpanan KKTP per (mapel × tingkat): satu nilai untuk seluruh
     * rombel di tingkat itu.
     *
     * @param  array<string, array<string, int|float|string|null>>  $kktp
     * @return array{saved: int, books: int}
     */
    private function simpanKktp(Request $request, ?string $schoolId, $user, string $academicYearId, string $semester, array $kktp): array
    {
        abort_unless(
            \App\Http\Controllers\NilaiKelasController::canManageNilaiSettings((string) $user?->id),
            403,
            'KKTP hanya dapat diatur oleh TU, KSP, atau Waka.'
        );

        $gradeLevelIds = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereIn('id', array_keys($kktp))
            ->pluck('id')
            ->all();

        abort_if($kktp !== [] && $gradeLevelIds === [], 403, 'Tingkat yang dikirim bukan milik satuan pendidikan Anda.');

        $kktpService = app(SubjectKktpService::class);
        $saved = 0;
        $books = 0;

        foreach ($kktp as $gradeLevelId => $subjects) {
            if (! in_array($gradeLevelId, $gradeLevelIds, true)) {
                continue;
            }

            $hasil = $kktpService->saveForGradeLevel(
                $schoolId,
                (string) $gradeLevelId,
                $academicYearId,
                $semester,
                (array) $subjects,
                $user->id,
            );

            $saved += $hasil['saved'];
            $books = $hasil['books'];
        }

        return ['saved' => $saved, 'books' => $books];
    }

    /**
     * Inti penyimpanan susunan rapor per tingkat: asal mapel
     * (Pondok/Dinas/Pondok + Dinas) dan daftar mapel yang dicetak.
     * Nomor urut hanya ditulis bila pengguna TU/KSP/Waka.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $struktur
     * @return int jumlah mapel-tingkat yang diproses
     */
    private function simpanStruktur(Request $request, ?string $schoolId, $user, string $academicYearId, string $semester, array $struktur): int
    {
        abort_unless(
            app(KurikulumAccess::class)->isKurikulumTeam($user),
            403,
            'Hanya tim kurikulum (termasuk Waka/Kepala) yang dapat mengatur asal dan pilihan mapel rapor.'
        );

        $gradeLevelIds = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereIn('id', array_keys($struktur))
            ->pluck('id')
            ->all();

        abort_if($struktur !== [] && $gradeLevelIds === [], 403, 'Tingkat yang dikirim bukan milik satuan pendidikan Anda.');

        $orderService = app(RaporSubjectOrderService::class);
        $canManageNilaiSettings = \App\Http\Controllers\NilaiKelasController::canManageNilaiSettings((string) $user?->id);
        $diubah = 0;

        foreach ($struktur as $gradeLevelId => $subjects) {
            if (! in_array($gradeLevelId, $gradeLevelIds, true)) {
                continue;
            }

            $subjectIds = array_keys((array) $subjects);

            $structures = GradeLevelSubject::query()
                ->where('grade_level_id', $gradeLevelId)
                ->whereIn('subject_id', $subjectIds)
                ->forAcademicYear($academicYearId)
                ->orderByAcademicYearFirst()
                ->get()
                ->unique('subject_id')
                ->keyBy('subject_id');

            $raporIds = [];

            foreach ((array) $subjects as $subjectId => $input) {
                $structure = $structures->get($subjectId);

                if (! $structure) {
                    continue;
                }

                $source = $input['sumber'] ?? null;
                $structure->subject_source = array_key_exists((string) $source, GradeLevelSubject::SOURCE_OPTIONS)
                    ? $source
                    : null;

                // Nomor urut hanya boleh diubah TU/KSP/Waka. Peran lain tetap
                // bisa menyimpan asal mapel dan pilihan mapel rapor.
                if ($canManageNilaiSettings && array_key_exists('urutan', (array) $input)) {
                    $structure->sort_order = isset($input['urutan']) && $input['urutan'] !== ''
                        ? (int) $input['urutan']
                        : null;
                }

                if ($structure->isDirty()) {
                    $structure->save();
                }

                if ((string) ($input['rapor'] ?? '1') === '1') {
                    $raporIds[] = $subjectId;
                }

                $diubah++;
            }

            $orderService->saveReportSubjects(
                $schoolId,
                $academicYearId,
                $semester,
                $gradeLevelId,
                $raporIds,
            );
        }

        return $diubah;
    }
}
