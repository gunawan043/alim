<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Track;
use App\Models\User;
use App\Services\Academic\RombelSubjectProvisioner;
use App\Services\SchoolGroupService;
use App\Services\SchoolUnitService;
use App\Services\StudyGroupService;
use App\Support\StudentOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StudyGroupController extends Controller
{
    public function index(Request $request, string $userId)
    {
        $activeAcademicYear = AcademicYear::where('is_active', true)->first();
        $activeAcademicYearId = $activeAcademicYear?->id;
        $schoolId = $request->attributes->get('schoolContextId');

        $query = StudyGroup::with(['school', 'academicYear', 'gradeLevel', 'homeroomTeacher'])
            ->where('is_active', true);

        // Default: hanya rombel pada TAHUN AJARAN aktif, bukan sekadar
        // semua rombel yang kebetulan bersemester sama pada TA lama.
        if (! $request->boolean('semua_ta') && ! $request->filled('academic_year_id')) {
            if ($activeAcademicYearId) {
                $query->where('academic_year_id', $activeAcademicYearId);
            } elseif ($activeAcademicYear) {
                $query->whereHas('academicYear', fn ($q) => $q->where('semester', $activeAcademicYear->semester));
            }
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->academic_year_id);
        }

        $unitService = app(SchoolUnitService::class);
        if ($schoolId) {
            $readable = array_merge([$schoolId], $unitService->operationalSchoolIds($schoolId));
            $query->whereIn('school_id', $readable);
        } elseif ($request->filled('school_id')) {
            $query->where('school_id', $request->school_id);
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', "%{$request->search}%");
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        // Statistik ringkas (mengikuti filter konteks/TA, bukan pencarian).
        $statsGroupIds = (clone $query)->pluck('id');
        $activeAcademicYearId = AcademicYear::where('is_active', true)->value('id');

        // Hitungan santri per rombel mengikuti TA ROMBEL MASING-MASING (arsip),
        // bukan selalu TA aktif — berlaku juga pada mode "Semua Tahun Ajaran".
        // TA aktif: keanggotaan berjalan; TA arsip: seluruh penempatan periode tsb.
        $countsByGroup = StudentClassHistory::query()
            ->whereIn('student_class_histories.study_group_id', $statsGroupIds)
            ->join('study_groups as sg_period', 'sg_period.id', '=', 'student_class_histories.study_group_id')
            ->whereColumn('student_class_histories.academic_year_id', 'sg_period.academic_year_id')
            ->when(
                $activeAcademicYearId,
                function ($q) use ($activeAcademicYearId) {
                    $q->where(function ($qq) use ($activeAcademicYearId) {
                        $qq->where(function ($qqq) use ($activeAcademicYearId) {
                            $qqq->where('sg_period.academic_year_id', $activeAcademicYearId)
                                ->where('student_class_histories.is_active', true);
                        })->orWhere('sg_period.academic_year_id', '!=', $activeAcademicYearId);
                    });
                },
                fn ($q) => $q->where('student_class_histories.is_active', true)
            )
            ->groupBy('student_class_histories.study_group_id')
            ->selectRaw('student_class_histories.study_group_id as sg_id, COUNT(*) as total')
            ->pluck('total', 'sg_id');

        $stats = [
            'total' => $statsGroupIds->count(),
            'santri' => (int) $countsByGroup->sum(),
            'wali' => (clone $query)->whereNotNull('homeroom_teacher_id')->count(),
            'kapasitas' => (int) (clone $query)->sum('capacity'),
        ];

        $studyGroups = $query->orderedByGrade()->paginate(15)->withQueryString();

        // Load student counts per study group (TA rombel masing-masing).
        $sgIds = $studyGroups->pluck('id');
        $counts = $countsByGroup->only($sgIds->all());

        $studyGroups->getCollection()->transform(function ($sg) use ($counts) {
            $sg->studentCount = $counts[$sg->id] ?? 0;

            return $sg;
        });

        $schools = School::orderBy('name')->get();
        $academicYears = AcademicYear::orderBy('name', 'desc')->get();
        $isGlobalView = $request->attributes->get('isGlobalView') === true;

        $readOnlySchoolIds = $schoolId ? $unitService->operationalSchoolIds($schoolId) : [];

        // ── Pengaturan jurusan (hanya bila tampilan ini murni Kelas 11/12) ──
        $jurusan = $this->jurusanContext($request, $studyGroups, $readOnlySchoolIds);

        return view('study-groups.index', array_merge(
            compact('studyGroups', 'schools', 'academicYears', 'stats', 'userId', 'isGlobalView', 'readOnlySchoolIds'),
            ['jurusan' => $jurusan],
            $jurusan,
        ));
    }

    /**
     * Ringkasan pengaturan jurusan untuk kotak "Jurusan & Mapel Rombel".
     *
     * Kotak hanya ditampilkan bila seluruh rombel pada tampilan ini berada
     * di Kelas 11/12 — tingkat lain tidak mengenal penjurusan.
     *
     * @return array{
     *     aktif: bool, tracks: Collection, track_labels: array<string, string>,
     *     jurusan_rows: array<int, array<string, mixed>>, peringatan: array<int, string>,
     *     sekolah_id: ?string, tahun_ajaran_id: ?string
     * }
     */
    private function jurusanContext(Request $request, $studyGroups, array $readOnlySchoolIds): array
    {
        $rows = $studyGroups->getCollection();

        if ($rows->isEmpty()) {
            return $this->emptyJurusanContext($request->input('academic_year_id'));
        }

        $semuaKelasAtas = $rows->every(fn (StudyGroup $sg) => (bool) $sg->gradeLevel?->raporSubjectsPerStudyGroup());

        if (! $semuaKelasAtas) {
            return $this->emptyJurusanContext($request->input('academic_year_id'));
        }

        $schoolsInView = $rows->pluck('school_id')->unique()->values();

        if ($schoolsInView->count() !== 1) {
            return $this->emptyJurusanContext($request->input('academic_year_id'));
        }

        $viewSchoolId = (string) $schoolsInView->first();
        $tahunAjaranId = $request->input('academic_year_id')
            ?: ($rows->first()->academic_year_id ?? null);

        $tracks = Track::forSchool($viewSchoolId);
        $labels = $tracks->mapWithKeys(fn (Track $t) => [$t->code => $t->label()])->all();

        $struktur = $this->strukturMapelTingkat(
            $rows->pluck('grade_level_id')->unique()->filter()->values()->all(),
            $tahunAjaranId,
        );

        $jurusanRows = [];

        foreach ($rows->sortBy(fn (StudyGroup $sg) => [(int) $sg->gradeLevel?->level, $sg->name]) as $sg) {
            $jurusanRows[] = [
                'id' => $sg->id,
                'nama' => $sg->name,
                'tingkat' => $sg->gradeLevel?->name ?? '-',
                'tahun_ajaran' => $sg->academicYear?->name ?? '-',
                'peminatan' => $sg->peminatan ?: null,
                'ringkasan' => $this->ringkasanMapelRombel((string) $sg->grade_level_id, $sg->peminatan ?: null, $struktur, $labels),
                'read_only' => in_array($sg->school_id, $readOnlySchoolIds, true),
            ];
        }

        // Mapel bertanda jurusan yang tidak punya rombel pemakai pada TA ini
        // tidak akan sampai ke rombel mana pun — perlu ditindaklanjuti.
        $dipakai = $rows->pluck('peminatan')->filter()->unique()->all();
        $peringatan = [];

        foreach ($struktur as $key => $grup) {
            foreach (array_keys($grup['jurusan'] ?? []) as $kode) {
                if (isset($dipakai[$kode])) {
                    continue;
                }

                $nama = $labels[$kode] ?? $kode;
                $jumlah = count($grup['jurusan'][$kode]);
                $peringatan[$kode] = "Mapel jurusan {$nama} ({$jumlah} mapel) tidak masuk ke rombel mana pun karena belum ada rombel berjurusan {$nama} pada periode ini.";
            }
        }

        return [
            'aktif' => true,
            'tracks' => $tracks,
            'track_labels' => $labels,
            'jurusan_rows' => $jurusanRows,
            'peringatan' => array_values($peringatan),
            'sekolah_id' => $viewSchoolId,
            'tahun_ajaran_id' => $tahunAjaranId,
        ];
    }

    /**
     * Ringkasan jurusan satu rombel untuk halaman detail rombel.
     *
     * @return array<string, mixed>|null null bila tingkat tidak mengenal penjurusan
     */
    private function jurusanRombel(StudyGroup $studyGroup): ?array
    {
        if (! $studyGroup->gradeLevel?->raporSubjectsPerStudyGroup()) {
            return null;
        }

        $tracks = Track::forSchool($studyGroup->school_id);
        $labels = $tracks->mapWithKeys(fn (Track $t) => [$t->code => $t->label()])->all();

        $struktur = $this->strukturMapelTingkat([$studyGroup->grade_level_id], $studyGroup->academic_year_id);

        // Jumlah mapel per penanda jurusan pada tingkat ini (struktur Peta);
        // dari situ diturunkan mapel yang belum diterima rombel ini.
        $perJurusan = [];
        foreach ($struktur[(string) $studyGroup->grade_level_id]['jurusan'] ?? [] as $kode => $mapel) {
            $perJurusan[$kode] = count($mapel);
        }

        $aktif = StudyGroupSubject::query()
            ->where('study_group_id', $studyGroup->id)
            ->where('is_active', true)
            ->count();

        $kode = $studyGroup->peminatan ?: null;

        return [
            'peminatan' => $kode,
            'label' => $kode ? ($labels[$kode] ?? Str::headline(str_replace('_', ' ', $kode))) : null,
            'terdaftar' => $kode === null || isset($labels[$kode]),
            'jumlah_aktif' => $aktif,
            'ringkasan' => $this->ringkasanMapelRombel(
                (string) $studyGroup->grade_level_id,
                $kode,
                $struktur,
                $labels,
            ),
            // Jurusan yang punya mapel di tingkat ini, untuk pilihan cepat.
            'tracks' => $tracks,
            'daftar_mapel_jurusan_lain' => collect($perJurusan)
                ->filter(fn ($jumlah, $k) => $k !== $kode && $jumlah > 0)
                ->map(fn ($jumlah, $k) => ($labels[$k] ?? strtoupper($k))." ({$jumlah} mapel)")
                ->values()
                ->all(),
        ];
    }

    /**
     * Sebaran mapel tingkat per (tingkat × kode jurusan).
     *
     * Satu baris per (tingkat, kode jurusan, mapel): versi TA terpilih
     * didahulukan, baris lama (tanpa TA) menjadi cadangan.
     *
     * @param  array<int, string>  $gradeLevelIds
     * @return array<string, array{seen: array<string, bool>, umum: array<string, bool>, jurusan: array<string, array<string, bool>>}>
     */
    private function strukturMapelTingkat(array $gradeLevelIds, ?string $tahunAjaranId): array
    {
        if ($gradeLevelIds === []) {
            return [];
        }

        $rows = GradeLevelSubject::query()
            ->where('is_active', true)
            ->whereIn('grade_level_id', $gradeLevelIds)
            ->when($tahunAjaranId, fn ($q) => $q->forAcademicYear($tahunAjaranId))
            ->orderByAcademicYearFirst()
            ->get(['grade_level_id', 'subject_id', 'track', 'academic_year_id'])
            ->unique(fn (GradeLevelSubject $r) => $r->grade_level_id.'|'.($r->track ?? '').'|'.$r->subject_id);

        $perTingkat = [];

        foreach ($rows as $row) {
            $key = (string) $row->grade_level_id;
            $perTingkat[$key]['seen'][$row->subject_id] ??= true;

            if (RombelSubjectProvisioner::isTrackUmum($row->track)) {
                $perTingkat[$key]['umum'][$row->subject_id] ??= true;
            } else {
                $perTingkat[$key]['jurusan'][$row->track][$row->subject_id] = true;
            }
        }

        return $perTingkat;
    }

    /**
     * @param  array<string, array<string, mixed>>  $struktur
     * @param  array<string, string>  $labels
     */
    private function ringkasanMapelRombel(string $gradeLevelId, ?string $kode, array $struktur, array $labels): string
    {
        $umum = count($struktur[$gradeLevelId]['umum'] ?? []);
        $semua = count($struktur[$gradeLevelId]['seen'] ?? []);

        if (blank($kode)) {
            return "Semua mapel tingkat ({$semua})";
        }

        $jurusanMapel = count($struktur[$gradeLevelId]['jurusan'][$kode] ?? []);

        return ($umum + $jurusanMapel)." mapel: {$umum} umum + {$jurusanMapel} ".($labels[$kode] ?? $kode);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyJurusanContext(?string $tahunAjaranId): array
    {
        return [
            'aktif' => false,
            'tracks' => collect(),
            'track_labels' => [],
            'jurusan_rows' => [],
            'peringatan' => [],
            'sekolah_id' => null,
            'tahun_ajaran_id' => $tahunAjaranId,
        ];
    }

    public function create(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId) {
            $schools = School::where('id', $schoolId)->get();
            $gradeLevels = GradeLevel::where('school_id', $schoolId)->orderBy('level')->get();
            $teacherIds = SchoolGroupService::userIdsForSchool($schoolId);
            $nonTeachingIds = usersHavingPermission('general_staff.ineligible');
            $teachers = User::query()
                ->when(! empty($nonTeachingIds), fn ($q) => $q->whereNotIn('users.id', $nonTeachingIds))
                ->when(! empty($teacherIds), fn ($q) => $q->whereIn('users.id', $teacherIds))
                ->orderBy('name')->get();
        } else {
            $schools = School::orderBy('name')->get();
            $gradeLevels = collect();
            $teachers = collect();
        }
        $academicYears = AcademicYear::orderBy('name', 'desc')->get();

        $schoolContext = $schoolId ? School::find($schoolId) : null;

        return view('study-groups.create', compact(
            'schools', 'academicYears', 'gradeLevels', 'teachers', 'userId', 'schoolContext'
        ));
    }

    public function store(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $rules = [
            'academic_year_id' => 'required|exists:academic_years,id',
            'grade_level_id' => 'required|exists:grade_levels,id',
            // Penjurusan hanya untuk Kelas 11 & 12.
            'peminatan' => ['nullable', 'string', 'max:40', $this->jurusanHanyaKelasAtas()],
            'homeroom_teacher_id' => 'nullable|exists:users,id',
            'name' => 'required|string|max:50',
            'code' => 'nullable|string|max:20',
            'capacity' => 'nullable|integer|min:1|max:200',
            'room' => 'nullable|string|max:50',
            'curriculum_type' => 'nullable|in:merdeka,2013,ktsp',
            'shift' => 'nullable|in:pagi,siang',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ];
        if (! $schoolId) {
            $rules['school_id'] = 'required|exists:schools,id';
        }

        $data = $request->validate($rules);

        if ($schoolId) {
            $data['school_id'] = $schoolId;
        }

        $data['peminatan'] = filled($data['peminatan'] ?? null) ? Track::normalizeCode($data['peminatan']) : null;

        $unitService = app(SchoolUnitService::class);
        $data['unit_type'] = $unitService->isOperational($data['school_id']) ? 'operational' : 'primary';
        $data['data_owner_school_id'] = $unitService->primarySchoolId($data['school_id']) ?: $data['school_id'];

        $exists = StudyGroup::where('school_id', $data['school_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('grade_level_id', $data['grade_level_id'] ?? null)
            ->where('name', $data['name'])
            ->exists();
        if ($exists) {
            return back()->withInput()->with('error', 'Rombel dengan nama ini sudah ada pada sekolah, tahun ajaran, dan tingkat tersebut.');
        }

        $studyGroup = StudyGroup::create($data);
        $this->provisionSubjectsFromGradeLevel($studyGroup);

        return redirect()->route('user.study-groups.show', ['userId' => $userId, 'id' => $studyGroup->id])
            ->with('success', 'Rombel berhasil disimpan.');
    }

    public function show(string $userId, string $id)
    {
        $activeAcademicYear = AcademicYear::where('is_active', true)->first();

        $studyGroup = StudyGroup::with([
            'school', 'academicYear', 'gradeLevel', 'homeroomTeacher',
        ])->findOrFail($id);

        $schoolId = request()->attributes->get('schoolContextId');
        if ($schoolId && ! app(SchoolUnitService::class)->canReadSchool($schoolId, $studyGroup->school_id)) {
            abort(403, 'Akses ditolak.');
        }

        // Urutan anggota rombel: NIS (bawaan sekolah bisa diubah lewat ?sort=),
        // sama seperti daftar santri di modul lain.
        $studentOrder = StudentOrder::resolve(request(), $schoolId ?: $studyGroup->school_id);
        $studentDirection = StudentOrder::resolveDirection(request());

        $activeHistories = $studyGroup->studentClassHistories()
            ->with('student:id,name,nisn,nis,gender')
            ->where('academic_year_id', $studyGroup->academic_year_id)
            ->when(
                ! $activeAcademicYear || (string) $studyGroup->academic_year_id === (string) $activeAcademicYear->id,
                fn ($q) => $q->where('is_active', true)
            )
            ->orderByDesc('is_active')
            ->orderedByStudent($studentOrder)
            ->get();

        $isArchiveGroup = $activeAcademicYear
            && (string) $studyGroup->academic_year_id !== (string) $activeAcademicYear->id;

        $readOnly = $schoolId
            && app(SchoolUnitService::class)->canReadSchool($schoolId, $studyGroup->school_id)
            && ! app(SchoolUnitService::class)->canManageSchool($schoolId, $studyGroup->school_id);

        return view('study-groups.show', compact(
            'studyGroup', 'userId', 'activeHistories', 'activeAcademicYear',
            'isArchiveGroup', 'readOnly', 'studentOrder', 'studentDirection'
        ) + ['jurusanRombel' => $this->jurusanRombel($studyGroup)]);
    }

    public function edit(string $userId, string $id)
    {
        $studyGroup = StudyGroup::findOrFail($id);
        $schoolId = request()->attributes->get('schoolContextId');

        if ($schoolId && ! app(SchoolUnitService::class)->canManageSchool($schoolId, $studyGroup->school_id)) {
            abort(403, 'Rombel unit operasional hanya dapat diubah oleh unit operasional.');
        }

        $schools = School::orderBy('name')->get();
        $academicYears = AcademicYear::orderBy('name', 'desc')->get();
        $gradeLevels = GradeLevel::where('school_id', $studyGroup->school_id)->orderBy('level')->get();
        $teacherIds = SchoolGroupService::userIdsForSchool($studyGroup->school_id);
        $nonTeachingIds = usersHavingPermission('general_staff.ineligible');
        $teachers = User::query()
            ->when(! empty($nonTeachingIds), fn ($q) => $q->whereNotIn('users.id', $nonTeachingIds))
            ->when(! empty($teacherIds), fn ($q) => $q->whereIn('users.id', $teacherIds))
            ->orderBy('name')->get();
        $schoolContext = $schoolId ? School::find($schoolId) : null;

        return view('study-groups.edit', compact(
            'studyGroup', 'schools', 'academicYears', 'gradeLevels', 'teachers', 'userId', 'schoolContext'
        ));
    }

    public function update(Request $request, string $userId, string $id)
    {
        $studyGroup = StudyGroup::findOrFail($id);
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId && ! app(SchoolUnitService::class)->canManageSchool($schoolId, $studyGroup->school_id)) {
            abort(403, 'Rombel unit operasional hanya dapat diubah oleh unit operasional.');
        }

        $rules = [
            'academic_year_id' => 'required|exists:academic_years,id',
            'grade_level_id' => 'required|exists:grade_levels,id',
            // Penjurusan hanya untuk Kelas 11 & 12.
            'peminatan' => ['nullable', 'string', 'max:40', $this->jurusanHanyaKelasAtas()],
            'homeroom_teacher_id' => 'nullable|exists:users,id',
            'name' => 'required|string|max:50',
            'code' => 'nullable|string|max:20',
            'capacity' => 'nullable|integer|min:1|max:200',
            'room' => 'nullable|string|max:50',
            'curriculum_type' => 'nullable|in:merdeka,2013,ktsp',
            'shift' => 'nullable|in:pagi,siang',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ];
        if (! $schoolId) {
            $rules['school_id'] = 'required|exists:schools,id';
        }

        $data = $request->validate($rules);

        if ($schoolId) {
            $data['school_id'] = $schoolId;
        }

        $data['peminatan'] = filled($data['peminatan'] ?? null) ? Track::normalizeCode($data['peminatan']) : null;

        $exists = StudyGroup::where('school_id', $data['school_id'])
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('grade_level_id', $data['grade_level_id'] ?? null)
            ->where('name', $data['name'])
            ->where('id', '!=', $id)
            ->exists();
        if ($exists) {
            return back()->withInput()->with('error', 'Rombel dengan nama ini sudah ada pada sekolah, tahun ajaran, dan tingkat tersebut.');
        }

        $studyGroup->update($data);

        return redirect()->route('user.study-groups.show', ['userId' => $userId, 'id' => $studyGroup->id])
            ->with('success', 'Rombel berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $studyGroup = StudyGroup::findOrFail($id);
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId && ! app(SchoolUnitService::class)->canManageSchool($schoolId, $studyGroup->school_id)) {
            abort(403, 'Rombel unit operasional hanya dapat diubah oleh unit operasional.');
        }

        try {
            app(StudyGroupService::class)->deleteSafely($studyGroup);
        } catch (\Throwable $e) {
            Log::warning('Hapus rombel gagal: '.$e->getMessage(), [
                'study_group_id' => $id,
            ]);

            return redirect()->route('user.study-groups.index', ['userId' => $userId])
                ->with('error', 'Rombel tidak dapat dihapus karena masih terkait data lain (jadwal/riwayat). Periksa kembali.');
        }

        return redirect()->route('user.study-groups.index', ['userId' => $userId])
            ->with('success', 'Rombel berhasil dihapus.');
    }

    /**
     * Salin mapel + alokasi JP dari tingkat ke rombel baru.
     * Tanpa ini, JP kosong di SK karena study_group_subjects belum ada.
     */
    private function provisionSubjectsFromGradeLevel(StudyGroup $studyGroup): void
    {
        $subjects = GradeLevelSubject::query()
            ->forAcademicYear($studyGroup->academic_year_id)
            ->where('grade_level_id', $studyGroup->grade_level_id)
            ->where('is_active', true)
            ->get();

        foreach ($subjects as $subject) {
            StudyGroupSubject::updateOrCreate(
                [
                    'study_group_id' => $studyGroup->id,
                    'subject_id' => $subject->subject_id,
                ],
                [
                    'school_id' => $studyGroup->school_id,
                    'academic_year_id' => $studyGroup->academic_year_id,
                    'weekly_hours' => (float) ($subject->allocation_hours ?: 2),
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * Penjurusan hanya berlaku untuk Kelas 11 & 12 dan kodenya harus
     * terdaftar pada master jurusan sekolah (halaman Rombongan Belajar).
     * Tingkat lain yang mengirim jurusan ditolak agar kolomnya tidak
     * pernah terisi.
     */
    protected function jurusanHanyaKelasAtas(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (blank($value)) {
                return;
            }

            $gradeLevel = GradeLevel::query()->find(request()->input('grade_level_id'));

            if ($gradeLevel === null) {
                return;
            }

            if (! $gradeLevel->raporSubjectsPerStudyGroup()) {
                $fail('Jurusan hanya berlaku untuk Kelas 11 dan 12.');

                return;
            }

            $code = Track::normalizeCode((string) $value);
            $schoolId = request()->attributes->get('schoolContextId') ?: request()->input('school_id');

            if (! Track::query()->where('school_id', $schoolId ?: $gradeLevel->school_id)->where('code', $code)->exists()) {
                $fail('Jurusan tidak terdaftar. Tambahkan dulu pada Daftar Jurusan di halaman Rombongan Belajar.');
            }
        };
    }
}
