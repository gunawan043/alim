<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Exports\InstitutionDecreeTemplateExport;
use App\Imports\InstitutionDecreeImport;
use App\Models\AcademicYear;
use App\Models\AdditionalTaskType;
use App\Models\GtkAdditionalTask;
use App\Models\GtkCrossUnitAssignment;
use App\Models\GradeLevelSubject;
use App\Models\GtkEmployment;
use App\Models\GtkWorkUnit;
use App\Models\InstitutionDecree;
use App\Models\InstitutionDecreeBackup;
use App\Models\OtherTeacherTask;
use App\Models\School;
use App\Models\StructuralAssignment;
use App\Models\StructuralPosition;
use App\Models\StudyGroup;
use App\Models\StudyGroupSubject;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\DecreePositionOrdering;
use App\Services\Documents\DocumentSigningService;
use App\Services\Documents\DocumentVisualService;
use App\Services\Documents\SchoolLeaderService;
use App\Services\InstitutionDecreeBackupService;
use App\Services\InstitutionDecreeMatrixService;
use App\Services\InstitutionDecreePayloadService;
use App\Services\InstitutionDecreeService;
use App\Services\Pdf\DocumentPdfService;
use App\Services\SchoolGroupService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InstitutionDecreeController extends Controller
{
    public function index(Request $request, string $userId)
    {
        $query = InstitutionDecree::with(['academicYear', 'signer', 'school']);

        $schoolId = $request->attributes->get('schoolContextId');
        $currentUser = auth()->user();
        $isGlobal = canPermission('institution-decree-all-access');

        if ($isGlobal) {
            if ($request->filled('school_id')) {
                $query->where('school_id', $request->school_id);
            }
        } elseif ($schoolId) {
            $query->where('school_id', $schoolId);
        } else {
            $query->whereNull('school_id');
        }

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->academic_year_id);
        }
        if ($request->filled('decree_type')) {
            $query->where('decree_type', 'like', "%{$request->decree_type}%");
        }
        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('decree_number', 'like', "%{$request->search}%")
                ->orWhere('title', 'like', "%{$request->search}%"));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $decrees = $query->orderByDesc('issued_date')->paginate(15)->withQueryString();
        $academicYears = AcademicYear::orderByDesc('name')->get();
        $schools = School::orderBy('name')->get();

        return view('institution-decrees.index', compact('decrees', 'academicYears', 'schools', 'userId'));
    }

    public function create(Request $request, string $userId)
    {
        $schoolContextId = $request->attributes->get('schoolContextId');
        $currentUser = auth()->user();
        $isGlobal = canPermission('institution-decree-all-access');

        // Super Admin: school from query param, others from session
        $selectedSchoolId = $isGlobal
            ? ($request->filled('school_id') ? $request->school_id : null)
            : $schoolContextId;

        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : (AcademicYear::active()->first()?->id);

        $academicYears = AcademicYear::orderByDesc('name')->get();
        $activeYear = AcademicYear::active()->first();
        $signers = $this->availableSigners($selectedSchoolId);
        $schools = School::orderBy('name')->get();

        // Matrix data — only load if school is selected
        $teachers = collect();
        $subjects = collect();
        $studyGroups = collect();

        $crossUnitAssignments = collect();
        // GTK yang sudah terhubung ke SK ini lewat penugasan/tugas. Roster
        // editor wajib memuat mereka walau jabatannya di luar daftar guru:
        // bila hilang dari editor, penyimpanan berikutnya menghapus SK-nya.
        $linkedTeacherIds = collect();
        if ($request->filled('decree_id')) {
            $linkedDecreeId = (string) $request->input('decree_id');
            $linkedTeacherIds = TeachingAssignment::where('decree_id', $linkedDecreeId)
                ->where('status', 'active')
                ->pluck('teacher_id')
                ->merge(
                    OtherTeacherTask::where('decree_id', $linkedDecreeId)
                        ->where('is_active', true)
                        ->pluck('teacher_id')
                )
                ->filter()
                ->unique()
                ->values();
        }

        if ($selectedSchoolId) {
            // GTK internal sekolah + GTK yang ditugaskan resmi oleh Personalia/Pondok.
            $crossUnitAssignments = GtkCrossUnitAssignment::with(['subject:id,name', 'homeWorkUnit:id,name'])
                ->where('school_id', $selectedSchoolId)
                ->when($selectedAyId, fn ($q) => $q->where('academic_year_id', $selectedAyId))
                ->active()
                ->get();

            $schoolTeacherIds = $this->gtkRosterSk($selectedSchoolId, $selectedAyId);
            $teacherIds = collect($schoolTeacherIds)
                ->merge($crossUnitAssignments->pluck('user_id'))
                ->merge($linkedTeacherIds)
                ->unique()
                ->values();

            $nonTeachingIds = usersHavingPermission('general_staff.ineligible');
            $teachers = User::query()
                ->when(! empty($nonTeachingIds), fn ($q) => $q
                    ->where(fn ($w) => $w->whereNotIn('users.id', $nonTeachingIds)
                        ->orWhereIn('users.id', $linkedTeacherIds)))
                ->whereIn('users.id', $teacherIds)
                ->orderBy('name')->get();

            $subjects = Subject::where('is_active', true)
                ->when($selectedSchoolId, fn ($q) => $q->where('school_id', $selectedSchoolId))
                ->orderBy('name')->get();

            if ($selectedAyId) {
                $studyGroups = StudyGroup::with('gradeLevel')
                    ->where('school_id', $selectedSchoolId)
                    ->where('academic_year_id', $selectedAyId)
                    ->where('is_active', true)
                    ->get()
                    ->sortBy(fn ($sg) => [$sg->gradeLevel->level ?? 0, $sg->name])
                    ->values();
            }
        }

        $selectedSchool = $selectedSchoolId ? School::find($selectedSchoolId) : null;

        $currentAssignments = [];
        $currentTasks = [];
        $currentPositions = [];
        $currentPositionIds = [];
        $positionOptions = collect();
        $jpDefaults = [];
        $taskTypeOptions = collect();
        $pendampingSubjects = [];
        $pendampingHoursByGrade = [];
        $crossUnitByTeacher = $crossUnitAssignments->keyBy('user_id');
        // SD IT kelas 1–3: Wali Kelas otomatis mengajar mapel ini di kelasnya
        // dan menjadi Guru Pendamping mapel yang sama di rombel lain tingkat itu.
        $autoWaliSubjects = $this->autoWaliSubjectsFor($selectedSchool);
        if ($teachers->isNotEmpty()) {
            $teacherIds = $teachers->pluck('id');
            $workUnitId = $selectedSchool?->work_unit_id;

            $jpDefaults = StudyGroupSubject::query()
                ->whereIn('study_group_id', $studyGroups->pluck('id'))
                ->whereIn('subject_id', $subjects->pluck('id'))
                ->where('is_active', true)
                ->get()
                ->mapWithKeys(fn ($row) => [$row->subject_id.'|'.$row->study_group_id => (float) $row->weekly_hours])
                ->all();

            // Default JP untuk MATRIKS diambil dari Peta Kurikulum (sumber yang
            // diatur user), bukan dari jadwal rombel: jadwal bisa tertinggal
            // dari Peta sehingga editor menampilkan angka lama (mis. 2 JP
            // padahal Peta jurusan 3 JP).
            $jpDefaults = array_merge(
                $jpDefaults,
                $this->petaDefaults($studyGroups, $selectedAyId),
            );

            $teachingRows = TeachingAssignment::with(['subject:id,name', 'studyGroup:id,name'])
                ->whereIn('teacher_id', $teacherIds)
                ->where('status', 'active')
                ->when($selectedSchoolId, fn ($q) => $q->where('school_id', $selectedSchoolId))
                ->when($selectedAyId, fn ($q) => $q->where('academic_year_id', $selectedAyId))
                ->get();

            $structuralRows = StructuralAssignment::with('position:id,name')
                ->whereIn('user_id', $teacherIds)
                ->where('status', 'active')
                ->when($selectedSchoolId, fn ($q) => $q->where('school_id', $selectedSchoolId))
                ->when($selectedAyId, fn ($q) => $q->where('academic_year_id', $selectedAyId))
                ->get()
                ->keyBy('user_id');

            $employmentRows = GtkEmployment::with('jabatanRel:id,name')
                ->whereIn('user_id', $teacherIds)
                ->when($selectedSchoolId, fn ($q) => $q->where('school_id', $selectedSchoolId))
                ->orderByDesc('academic_year_id')
                ->get()
                ->groupBy('user_id');

            $workUnitRows = GtkWorkUnit::with('position:id,name')
                ->whereIn('user_id', $teacherIds)
                ->get()
                ->groupBy('user_id');

            // Jabatan pada satuan kerja: utamakan relasi position_id, teks hanya cadangan.
            $workUnitPositionNames = GtkWorkUnit::with('position:id,name')
                ->when($workUnitId, fn ($q) => $q->where('work_unit_id', $workUnitId))
                ->get()
                ->map(fn ($row) => $row->position?->name ?? $row->jabatan)
                ->filter()
                ->map(fn ($name) => mb_strtolower(trim($name)))
                ->unique();

            // Daftar jabatan harus lengkap untuk Satuan Pendidikan, bukan hanya
            // jabatan yang kebetulan sudah dipakai pada satu work unit.
            $positionOptions = StructuralPosition::active()
                ->whereHas('jenisGtk', fn ($q) => $q->where('nama', 'like', '%Satuan Pendidikan%'))
                ->orderBy('urutan')
                ->orderBy('name')
                ->get(['id', 'name', 'urutan'])
                ->values();

            if ($positionOptions->isEmpty()) {
                $positionOptions = StructuralPosition::active()
                    ->orderBy('urutan')
                    ->orderBy('name')
                    ->get(['id', 'name', 'urutan']);
            }

            $positionOptionsByName = $positionOptions->keyBy(fn ($position) => mb_strtolower($position->name));

            $currentPositions = [];
            $currentPositionIds = [];
            foreach ($teachers as $teacher) {
                $structural = $structuralRows->get($teacher->id);
                $employment = $employmentRows->get($teacher->id)?->first();
                $externalAssignment = $crossUnitByTeacher->get($teacher->id);
                $homeWorkUnitId = $externalAssignment?->home_work_unit_id;
                $workUnitRow = $workUnitRows->get($teacher->id)?->firstWhere('work_unit_id', $homeWorkUnitId ?: $workUnitId);
                $workUnitPosition = $workUnitRow?->position?->name ?? $workUnitRow?->jabatan;
                $positionName = $workUnitPosition
                    ?? $structural?->position?->name
                    ?? $employment?->jabatanRel?->name
                    ?? $employment?->jabatan
                    ?? 'GTK';
                $currentPositions[$teacher->id] = $positionName;
                $currentPositionIds[$teacher->id] = $workUnitRow?->position_id
                    ?? $structural?->position_id
                    ?? $employment?->jabatan_id
                    ?? $positionOptionsByName->get(mb_strtolower($positionName))?->id;
            }

            $additionalRows = GtkAdditionalTask::with('additionalTaskType:id,nama,kode')
                ->whereIn('user_id', $teacherIds)
                ->when($workUnitId, fn ($q) => $q->where('work_unit_id', $workUnitId))
                ->get();

            $showHours = app(\App\Services\AdditionalTaskHours::class);
            $showTaskHourMap = $showHours->forWorkUnit($workUnitId);

            $otherRows = OtherTeacherTask::with(['additionalTaskType:id,nama,kode', 'studyGroup:id,name'])
                ->whereIn('teacher_id', $teacherIds)
                ->where(fn ($q) => $q->whereNull('decree_id')
                    ->orWhere('decree_id', $request->input('decree_id')))
                ->where('is_active', true)
                ->when($selectedSchoolId, fn ($q) => $q->where('school_id', $selectedSchoolId))
                ->when($workUnitId, fn ($q) => $q->where(fn ($unit) => $unit
                    ->where('work_unit_id', $workUnitId)
                    ->orWhereNull('work_unit_id')
                    ->orWhere('work_unit_id', '')))
                ->get();

            foreach ($teachers as $teacher) {
                $currentAssignments[$teacher->id] = $teachingRows
                    ->where('teacher_id', $teacher->id)
                    ->when($request->filled('decree_id'), fn ($rows) => $rows
                        ->where(fn ($row) => (string) $row->decree_id === (string) $request->input('decree_id')
                            || $row->decree_id === null))
                    ->map(fn ($row) => [
                        'subject_id' => $row->subject_id,
                        'subject' => $row->subject?->name ?? '-',
                        'study_group_id' => $row->study_group_id,
                        'rombel' => $row->studyGroup?->name ?? '-',
                        'hours' => (int) $row->weekly_hours,
                    ])->values()->all();

                $currentTasks[$teacher->id] = collect($additionalRows->where('user_id', $teacher->id)
                    ->map(fn ($row) => [
                        'name' => $row->additionalTaskType?->nama ?? $row->nama_tugas,
                        'hours' => (int) $row->hours_per_week,
                        'code' => 'additional',
                        'study_group_id' => null,
                    ])->values()->all())
                    ->merge($otherRows->where('teacher_id', $teacher->id)->map(fn ($row) => [
                        'name' => $row->additionalTaskType?->nama ?? $row->task_name,
                        'hours' => $showHours->hoursTampil($row, $showTaskHourMap),
                        'code' => $row->additionalTaskType?->kode ?? $row->task_code,
                        'study_group_id' => $row->study_group_id,
                        'rombel' => $row->studyGroup?->name,
                    ])->values()->all())
                    ->values()->all();
            }

            // Sumber tunggal JP tugas tambahan: pengaturan satuan kerja.
            $taskHourMap = $showTaskHourMap;

            // SK Pembagian Tugas Mengajar hanya memakai jenis tugas milik
            // Tenaga Kependidikan Satuan Pendidikan. Tugas unit lain (UKS,
            // keasramaan, keuangan, dsb.) tidak boleh muncul di sini.
            $taskTypeOptions = AdditionalTaskType::active()
                ->whereHas('jenisGtk', fn ($q) => $q->where('nama', 'like', '%Satuan Pendidikan%'))
                ->orderBy('urutan')
                ->orderBy('nama')
                ->get(['id', 'nama', 'kode', 'jenis_gtk_id']);

            if ($taskTypeOptions->isEmpty()) {
                // Fallback aman: hanya jenis GTK para guru/staf di unit ini,
                // bukan seluruh master lintas unit.
                $jenisGtkIds = $employmentRows->flatten()->pluck('jenis_gtk_id')->filter()->unique();
                $taskTypeOptions = AdditionalTaskType::active()
                    ->when($jenisGtkIds->isNotEmpty(), fn ($q) => $q->whereIn('jenis_gtk_id', $jenisGtkIds))
                    ->orderBy('urutan')
                    ->orderBy('nama')
                    ->get(['id', 'nama', 'kode', 'jenis_gtk_id']);
            }

            $taskTypeOptions = $taskTypeOptions->map(fn ($type) => [
                'id' => $type->id,
                'nama' => $type->nama,
                'kode' => $type->kode,
                // null = satuan kerja belum mengatur; halaman SK menampilkan
                // jalan keluar ke pengaturan, bukan menebak angka.
                'hours' => array_key_exists($type->id, $taskHourMap) && ! $type->isGuruPendamping()
                    ? (float) $taskHourMap[$type->id]
                    : null,
                'settings_url' => route('user.schools.satuan-kerja.task-hours', [
                    'userId' => $userId,
                    'workUnitId' => $workUnitId,
                ]),
                'pendamping' => $type->isGuruPendamping(),
            ])->values();

            // Semua mapel aktif satuan pendidikan boleh didampingi, sama
            // seperti memilih mapel pada tugas mengajar. Kelasnya tidak dipilih
            // di sini: dicentang pada kolom rombel di matriks.
            $pendampingSubjects = $subjects->pluck('id')->map(fn ($id) => (string) $id)->all();

            // JP per mapel untuk tingkat kelas pada tahun ajaran SK ini.
            // Mapel berjurusan punya JP sendiri: kunci "tingkat|mapel|jurusan".
            // Penghitungan pendamping memilih baris sesuai jurusan rombel.
            $pendampingHoursByGrade = GradeLevelSubject::query()
                ->when($selectedAyId, fn ($q) => $q->forAcademicYear($selectedAyId)->orderByAcademicYearFirst())
                ->get(['subject_id', 'grade_level_id', 'allocation_hours', 'track'])
                ->groupBy(fn ($row) => $row->grade_level_id.'|'.$row->subject_id.'|'.(string) $row->track)
                ->map(fn ($rows) => (int) $rows->first()->allocation_hours)
                ->all();

            $positionOrder = $positionOptions->mapWithKeys(
                fn ($position) => [mb_strtolower($position->name) => (int) $position->urutan]
            )->all();
            $ordering = app(DecreePositionOrdering::class);
            $teachers = $teachers->sortBy(
                fn ($teacher) => $ordering->sortKeyWithMaster(
                    $currentPositions[$teacher->id] ?? '',
                    (string) $teacher->name,
                    $positionOrder
                )
            )->values();
        }

        // For non-global users, auto-select school from session and lock decree_type
        $canSelectSchool = $isGlobal;

        return view('institution-decrees.create', compact(
            'userId', 'schools', 'academicYears', 'activeYear', 'signers',
            'selectedSchoolId', 'selectedAyId', 'selectedSchool',
            'teachers', 'subjects', 'studyGroups', 'canSelectSchool', 'currentAssignments', 'currentTasks', 'currentPositions', 'currentPositionIds', 'positionOptions', 'jpDefaults', 'taskTypeOptions', 'crossUnitByTeacher', 'pendampingSubjects', 'pendampingHoursByGrade', 'autoWaliSubjects'
        ));
    }

    /**
     * JP bawaan matriks SK untuk tiap rombel, diambil dari Peta Kurikulum
     * sesuai jurusan rombel.
     *
     * Kunci "subject_id|study_group_id". Mapel berjurusan memakai baris
     * jurusan rombel; rombel tanpa jurusan memakai JP terbesar (semua baris
     * mapel itu diterimanya). Mapel dipecah per jurusan harus menang atas
     * jadwal rombel yang mungkin masih angka lama.
     *
     * @param  \Illuminate\Support\Collection<int, StudyGroup>  $studyGroups
     * @return array<string, float>
     */
    private function petaDefaults($studyGroups, ?string $academicYearId): array
    {
        if ($studyGroups->isEmpty()) {
            return [];
        }

        $rows = GradeLevelSubject::query()
            ->whereIn('grade_level_id', $studyGroups->pluck('grade_level_id')->unique()->all())
            ->when($academicYearId, fn ($q) => $q->forAcademicYear($academicYearId)->orderByAcademicYearFirst())
            ->where('is_active', true)
            ->get(['grade_level_id', 'subject_id', 'allocation_hours', 'track'])
            ->unique(fn ($row) => $row->grade_level_id.'|'.$row->subject_id.'|'.strtolower(trim((string) $row->track)))
            ->groupBy(fn ($row) => $row->grade_level_id.'|'.$row->subject_id);

        $hasil = [];

        foreach ($studyGroups as $group) {
            $peminatan = strtolower(trim((string) $group->peminatan));

            foreach ($rows as $key => $items) {
                [$gradeLevelId, $subjectId] = explode('|', (string) $key);

                if ($gradeLevelId !== (string) $group->grade_level_id) {
                    continue;
                }

                // Baris jurusan rombel menang; rombel tanpa jurusan memakai
                // JP terbesar (semua baris mapel itu diterimanya).
                $khusus = $peminatan === ''
                    ? null
                    : $items->first(fn ($row) => strtolower(trim((string) $row->track)) === $peminatan);

                $dipilih = $khusus
                    ?? ($peminatan === ''
                        ? $items->sortByDesc('allocation_hours')->first()
                        : $items->first(fn ($row) => blank($row->track)));

                if ($dipilih) {
                    $hasil[$subjectId.'|'.$group->id] = (float) $dipilih->allocation_hours;
                }
            }
        }

        return $hasil;
    }

    /**
     * GTK yang boleh tampil di roster SK sebuah sekolah.
     *
     * SchoolGroupService::gtkUserIdsForSchool() ikut mengembalikan seluruh GTK
     * work unit asrama yang terhubung ke sekolah. Asrama punya satuan kerja
     * sendiri, jadi GTK-nya hanya layak masuk SK sekolah bila memang punya
     * penugasan resmi: penugasan lintas unit, penugasan mengajar, atau tugas
     * tambahan pada sekolah ini.
     *
     * Penyaringan dikerjakan di sini, bukan di SchoolGroupService, karena
     * fungsi itu dipakai banyak modul lain yang sah membutuhkan daftar GTK
     * asrama.
     */
    private function gtkRosterSk(?string $schoolId, ?string $academicYearId): array
    {
        $ids = SchoolGroupService::gtkUserIdsForSchool($schoolId);

        if (! $schoolId) {
            return $ids;
        }

        // GTK yang tercatat di satuan kerja sekolah itu sendiri selalu boleh.
        $schoolWorkUnitId = School::whereKey($schoolId)->value('work_unit_id');
        $internalIds = $schoolWorkUnitId
            ? GtkWorkUnit::where('work_unit_id', $schoolWorkUnitId)->pluck('user_id')
                ->map(fn ($id) => (string) $id)->flip()
            : collect();

        // GTK asrama hanya boleh bila punya penugasan resmi di sekolah ini.
        $assignedIds = GtkCrossUnitAssignment::where('school_id', $schoolId)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->active()
            ->pluck('user_id')
            ->merge(
                TeachingAssignment::where('school_id', $schoolId)
                    ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
                    ->where('status', 'active')
                    ->pluck('teacher_id')
            )
            ->merge(
                OtherTeacherTask::where('school_id', $schoolId)
                    ->where('is_active', true)
                    ->pluck('teacher_id')
            )
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->flip();

        return collect($ids)
            ->map(fn ($id) => (string) $id)
            ->filter(fn ($id) => $internalIds->has($id) || $assignedIds->has($id))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Aturan Wali Kelas otomatis per tingkat untuk SD IT kelas 1–3.
     * Jenjang lain (SMP/SMA/PPS) dan kelas 4–6 tidak mendapat aturan apa pun.
     *
     * @return array<int, array{level:int, subjects:array<int,string>}>
     */
    private function autoWaliSubjectsFor(?School $school): array
    {
        if (! $school || $school->school_level !== 'sd') {
            return [];
        }

        $kelas12 = ['Matematika', 'Seni Budaya', 'Bahasa Indonesia', 'PJOK'];

        return [
            ['level' => 1, 'subjects' => $kelas12],
            ['level' => 2, 'subjects' => $kelas12],
            ['level' => 3, 'subjects' => ['Matematika', 'Seni Budaya', 'Bahasa Indonesia', 'IPAS', 'PJOK']],
        ];
    }

    public function store(Request $request, string $userId)
    {
        $schoolContextId = $request->attributes->get('schoolContextId');
        $currentUser = auth()->user();
        $isGlobal = canPermission('institution-decree-all-access');

        $selectedSchoolId = $isGlobal
            ? ($request->filled('school_id') ? $request->school_id : $schoolContextId)
            : $schoolContextId;

        $data = $request->validate([
            'decree_number' => 'required|string|max:100',
            'decree_type' => 'required|string|max:50',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'academic_year_id' => 'required|exists:academic_years,id',
            'issued_date' => 'required|date',
            'effective_date' => 'required|date|after_or_equal:issued_date',
            'end_date' => 'nullable|date|after_or_equal:effective_date',
            'signed_by' => 'nullable|exists:users,id',
            'signed_position' => 'nullable|string|max:100',
            'status' => 'required|in:draft,active,archived',
        ]);

        $exists = InstitutionDecree::where('decree_number', $data['decree_number'])->exists();
        if ($exists) {
            return back()->withInput()->with('error', 'Nomor SK sudah terdaftar.');
        }

        $data['school_id'] = $selectedSchoolId;
        $data = $this->defaultSigner($data, $selectedSchoolId);

        try {
            $decree = null;
            TransaksiKunci::jalankan(function () use (&$decree, $data, $request, $selectedSchoolId) {
                $decree = InstitutionDecree::create($data);

                if ($data['decree_type'] === 'SK Pembagian Tugas') {
                    $this->_saveMatrixFromJson($decree, $request, $selectedSchoolId);
                    $this->_savePositionsFromJson($request, $selectedSchoolId);
                }
            });
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree store failed', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', TransaksiKunci::pesanGagal($e, 'menyimpan'));
        }

        // Bekukan isi matriks saat SK diterbitkan agar cetak ulang konsisten.
        app(InstitutionDecreeMatrixService::class)->refreshSnapshot(
            $decree->fresh(),
            json_decode((string) $request->input('other_tasks_json'), true) ?: null,
        );

        // Cadangan pertama (draft) berisi isi yang baru saja disimpan.
        $this->simpanCadangan($decree->fresh(), 'simpan-awal');

        return redirect()->route('user.institution-decrees.show', [
            'userId' => $userId, 'id' => $decree->id,
        ])->with('success', 'Surat Keputusan berhasil disimpan.')->with(
            'decree_saved_at',
            $decree->fresh()->updated_at?->toIso8601String()
        );
    }

    /**
     * Simpan cadangan (draft) isi SK. Kegagalan cadangan tidak membatalkan
     * penyimpanan utama, tetapi dicatat agar bisa ditelusuri.
     */
    private function simpanCadangan(InstitutionDecree $decree, string $source, ?array $payload = null): void
    {
        try {
            app(InstitutionDecreeBackupService::class)->store($decree, $payload, $source);
        } catch (\Throwable $e) {
            Log::warning('Cadangan SK gagal dibuat', [
                'decree_id' => $decree->id,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function _savePositionsFromJson(Request $request, ?string $schoolId): void
    {
        $raw = $request->input('positions_json');
        $positions = $raw ? json_decode($raw, true) : [];

        app(InstitutionDecreePayloadService::class)
            ->savePositions(is_array($positions) ? $positions : [], $schoolId);
    }

    private function _saveMatrixFromJson($decree, $request, $schoolId)
    {
        // JSON rusak/tidak terkirim WAJIB dibedakan dari daftar kosong yang
        // memang disengaja. Sebelumnya `json_decode(...)` yang null dijadikan
        // [] lalu dikirim ke saveMatrix, sehingga satu payload rusak
        // menghapus seluruh penugasan SK tanpa peringatan.
        $assignments = $this->decodeJsonList($request->input('assignments_json'), 'assignments_json');
        $tasks = $this->decodeJsonList($request->input('other_tasks_json'), 'other_tasks_json');

        app(InstitutionDecreePayloadService::class)->saveMatrix(
            $decree,
            $assignments,
            $tasks,
            $schoolId
        );
    }

    /**
     * Decode payload JSON daftar. Mengembalikan null bila input tidak
     * dikirim, dan melempar DomainException bila isinya tidak bisa dibaca
     * (bukan array) — supaya pemanggil tidak memperlakukannya sebagai
     * "kosongkan semuanya".
     */
    private function decodeJsonList(mixed $raw, string $field): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $decoded = json_decode((string) $raw, true);

        if (! is_array($decoded)) {
            throw new \DomainException(
                'Isian '.$field.' tidak dapat dibaca sebagai data matriks. '
                .'Penyimpanan dibatalkan agar isi SK tidak terhapus; muat ulang halaman lalu simpan kembali.'
            );
        }

        return $decoded;
    }

    /**
     * Data matriks pembagian tugas (dipakai halaman detail & cetak SK).
     *
     * Sumbernya snapshot yang dibekukan saat SK diterbitkan, sehingga cetak ulang
     * tidak berubah ketika data master diperbarui.
     */
    private function buildDecreeMatrixData(InstitutionDecree $decree, bool $preferSnapshot = true): array
    {
        return app(InstitutionDecreeMatrixService::class)->renderData($decree, $preferSnapshot);
    }

    public function show(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with(['academicYear', 'school', 'signer', 'teachingAssignments'])->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        if ($request->wantsJson()) {
            return response()->json([
                'data' => $decree,
                'matrix' => $this->buildDecreeMatrixData($decree, ! $request->boolean('live')),
            ]);
        }

        try {
            return view('institution-decrees.show', array_merge(
                [
                    'decree' => $decree,
                    'userId' => $userId,
                    'printSettings' => $this->resolvePrintSettings($decree),
                ],
                $this->buildDecreeMatrixData($decree, ! $request->boolean('live'))
            ));
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree show failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            abort(500, 'Gagal memuat Surat Keputusan.');
        }
    }

    public function print(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with(['academicYear', 'school', 'signer', 'teachingAssignments'])->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        try {
            $matrixService = app(InstitutionDecreeMatrixService::class);

            // SK lama tanpa snapshot dibekukan saat pertama kali dicetak.
            if ($matrixService->decodeSnapshot($decree) === null) {
                $matrixService->refreshSnapshot($decree);
                $decree->refresh();
            }

            $printSettings = $this->resolvePrintSettings($decree);
            $verification = $this->issueVerification($decree);
            $documentMedia = app(DocumentVisualService::class)->viewData($decree->school, 'sk');
            $documentMedia = array_merge($documentMedia, [
                'show_ttd_ksp' => $printSettings['show_ttd_ksp'] && ($documentMedia['show_ttd_ksp'] ?? true),
                'show_stamp' => $printSettings['show_stamp'] && ($documentMedia['show_stamp'] ?? true),
                'ttd_width' => $printSettings['ttd_width'],
                'ttd_height' => $printSettings['ttd_height'],
                'ttd_margin' => $printSettings['ttd_margin'],
                'stamp_width' => $printSettings['stamp_width'],
                'stamp_height' => $printSettings['stamp_height'],
                'stamp_margin' => $printSettings['stamp_margin'],
                'kop' => $printSettings['show_kop']
                    ? app(DocumentVisualService::class)->imageDataUri($decree->school?->kop_path)
                    : null,
            ]);

            $leader = app(SchoolLeaderService::class);
            $principal = $decree->signer
                ? $leader->forUser($decree->signer, $decree->school, $decree->signer->name, $decree->signer->nupy ?? null)
                : $leader->forSchool($decree->school);
            $html = view('institution-decrees.print', array_merge(
                [
                    'decree' => $decree,
                    'userId' => $userId,
                    'verification' => $verification,
                    'documentMedia' => $documentMedia,
                    'principal' => $principal,
                    'printSettings' => $printSettings,
                ],
                $matrixService->renderData($decree, true)
            ))->render();

            $paper = match (strtolower((string) $printSettings['paper_size'])) {
                'folio' => 'folio',
                'letter' => 'letter',
                default => 'A4',
            };
            $orientation = $printSettings['orientation'] === 'portrait' ? 'portrait' : 'landscape';

            $pdf = app(DocumentPdfService::class)->renderHtml($html, $orientation, $paper);

            if ($verification) {
                app(DocumentSigningService::class)->finalize($verification['document'], $pdf);
            }

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="SK-'.$decree->decree_number.'.pdf"',
            ]);
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree print failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            abort(500, 'Gagal mencetak Surat Keputusan.');
        }
    }

    public function updatePrintSettings(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        $request->validate([
            'paper_size' => 'required|in:a4,folio,letter',
            'orientation' => 'required|in:landscape,portrait',
            'margin_top' => 'required|numeric|min:0|max:50',
            'margin_right' => 'required|numeric|min:0|max:50',
            'margin_bottom' => 'required|numeric|min:0|max:50',
            'margin_left' => 'required|numeric|min:0|max:50',
            'title_font_size' => 'required|numeric|min:6|max:30',
            'info_font_size' => 'required|numeric|min:5|max:24',
            'table_font_size' => 'required|numeric|min:5|max:20',
            'line_height' => 'required|numeric|min:1|max:2.5',
            'show_kop' => 'nullable|boolean',
            'show_ttd_ksp' => 'nullable|boolean',
            'show_stamp' => 'nullable|boolean',
            'ttd_width' => 'required|numeric|min:5|max:100',
            'ttd_height' => 'required|numeric|min:5|max:60',
            'ttd_margin' => 'nullable|numeric|min:0|max:30',
            'stamp_width' => 'required|numeric|min:5|max:100',
            'stamp_height' => 'required|numeric|min:5|max:100',
            'stamp_margin' => 'nullable|numeric|min:0|max:30',
            'city' => 'nullable|string|max:100',
        ]);

        $settings = [
            'paper_size' => $request->input('paper_size'),
            'orientation' => $request->input('orientation'),
            'margin_top' => (float) $request->input('margin_top'),
            'margin_right' => (float) $request->input('margin_right'),
            'margin_bottom' => (float) $request->input('margin_bottom'),
            'margin_left' => (float) $request->input('margin_left'),
            'title_font_size' => (float) $request->input('title_font_size'),
            'info_font_size' => (float) $request->input('info_font_size'),
            'table_font_size' => (float) $request->input('table_font_size'),
            'line_height' => (float) $request->input('line_height'),
            'show_kop' => $request->boolean('show_kop'),
            'show_ttd_ksp' => $request->boolean('show_ttd_ksp'),
            'show_stamp' => $request->boolean('show_stamp'),
            'ttd_width' => (float) $request->input('ttd_width'),
            'ttd_height' => (float) $request->input('ttd_height'),
            'ttd_margin' => (float) $request->input('ttd_margin', 2),
            'stamp_width' => (float) $request->input('stamp_width'),
            'stamp_height' => (float) $request->input('stamp_height'),
            'stamp_margin' => (float) $request->input('stamp_margin', 2),
            'city' => $request->input('city'),
        ];

        $decree->update(['print_settings' => $settings]);

        return back()->with('success', 'Pengaturan cetak SK berhasil disimpan.');
    }

    private function defaultPrintSettings(): array
    {
        return [
            'paper_size' => 'a4',
            'orientation' => 'landscape',
            'margin_top' => 15.0,
            'margin_right' => 15.0,
            'margin_bottom' => 15.0,
            'margin_left' => 20.0,
            'title_font_size' => 13.0,
            'info_font_size' => 10.0,
            'table_font_size' => 9.0,
            'line_height' => 1.25,
            'show_kop' => false,
            'show_ttd_ksp' => true,
            'show_stamp' => true,
            'ttd_width' => 30.0,
            'ttd_height' => 15.0,
            'ttd_margin' => 2.0,
            'stamp_width' => 30.0,
            'stamp_height' => 30.0,
            'stamp_margin' => 2.0,
            'city' => '',
        ];
    }

    private function resolvePrintSettings(InstitutionDecree $decree): array
    {
        return array_merge(
            $this->defaultPrintSettings(),
            is_array($decree->print_settings) ? $decree->print_settings : []
        );
    }

    /**
     * Daftarkan SK ke registry verifikasi publik.
     */
    private function issueVerification(InstitutionDecree $decree): ?array
    {
        try {
            $mode = app(DocumentVisualService::class)->modeForPrinting($decree->school, 'sk');

            if ($mode === 'visual') {
                return null;
            }

            $signers = [];

            if ($decree->signer?->name) {
                $leader = app(SchoolLeaderService::class)->forUser(
                    $decree->signer,
                    $decree->school,
                    $decree->signer->name,
                    $decree->signer->nupy ?? null,
                );
                $signers[] = [
                    'user_id' => $decree->signer->id,
                    'name' => $leader['display_name'],
                    'role' => $decree->signed_position ?: 'Penandatangan SK',
                ];
            }

            return app(DocumentSigningService::class)->issue([
                'document_type' => 'sk',
                'document_number' => $decree->decree_number,
                'title' => $decree->title,
                'school_id' => $decree->school_id,
                'academic_year_id' => $decree->academic_year_id,
                'subject_type' => 'institution_decree',
                'subject_id' => $decree->id,
                'issued_by' => auth()->id(),
                'validation_mode' => $mode,
                'metadata' => [
                    'signed_position' => $decree->signed_position,
                ],
            ], $signers);
        } catch (\Throwable $e) {
            Log::warning('Gagal menerbitkan registry SK: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Halaman Edit SK memakai format & editor yang sama dengan halaman Buat SK.
     */
    public function edit(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with(['academicYear', 'school', 'signer'])->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        $editRequest = Request::create($request->url(), 'GET', [
            'school_id' => $decree->school_id,
            'academic_year_id' => $decree->academic_year_id,
            'decree_id' => $decree->id,
        ]);
        $editRequest->attributes->set('schoolContextId', $request->attributes->get('schoolContextId'));

        $view = $this->create($editRequest, $userId);
        $data = $view->getData();

        $currentAssignments = $decree->teachingAssignments()
            ->with(['subject:id,name', 'studyGroup:id,name'])
            ->where('status', 'active')
            ->get()
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->map(fn ($assignment) => [
                'subject_id' => $assignment->subject_id,
                'subject' => $assignment->subject?->name,
                'study_group_id' => $assignment->study_group_id,
                'rombel' => $assignment->studyGroup?->name,
                'hours' => (int) $assignment->weekly_hours,
            ])->values()->all())
            ->all();

        // JP yang ditampilkan di editor memakai pengaturan satuan kerja, sama
        // seperti matriks SK. Tanpa ini tugas lama (wali kelas 12 JP) tetap
        // terbaca 12 di form padahal matriks sudah 3.
        $hours = app(\App\Services\AdditionalTaskHours::class);
        $taskHourMap = $hours->forWorkUnit($decree->school?->work_unit_id);

        $currentTasks = OtherTeacherTask::with([
            'additionalTaskType:id,nama,kode',
            'studyGroup:id,name',
            'pendampingSubjects.subject:id,name',
            'pendampingSubjects.studyGroup:id,name',
        ])
            ->where('decree_id', $decree->id)
            ->where('is_active', true)
            ->get()
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->map(fn ($task) => [
                'id' => $task->id,
                'name' => $task->additionalTaskType?->nama ?? $task->task_name,
                'hours' => $hours->hoursTampil($task, $taskHourMap),
                'code' => $task->additionalTaskType?->kode ?? $task->task_code,
                'study_group_id' => $task->study_group_id,
                'rombel' => $task->studyGroup?->name,
                // Pasangan mapel–kelas untuk Guru Pendamping. Mapel yang sama
                // di beberapa kelas digabung agar tabel tidak berulang.
                'pendamping' => $task->pendampingSubjects
                    ->groupBy(fn ($p) => (string) $p->subject_id)
                    ->map(fn ($pairs) => [
                        'subject_id' => (string) $pairs->first()->subject_id,
                        'subject' => $pairs->first()->subject?->name,
                        'group_ids' => $pairs->map(fn ($p) => (string) $p->study_group_id)->values()->all(),
                        'rombel' => $pairs->map(fn ($p) => $p->studyGroup?->name)->filter()->values()->all(),
                    ])
                    ->values()
                    ->all(),
            ])->values()->all())
            ->all();

        // Pastikan GTK yang sudah terhubung ke SK tetap ada di roster editor,
        // termasuk guru lintas lembaga dan guru yang hanya memegang tugas.
        $linkedIds = collect(array_keys($currentAssignments))
            ->merge(array_keys($currentTasks))
            ->unique();

        $teachers = $data['teachers'];
        $missingTeachers = User::whereIn('id', $linkedIds)
            ->whereNotIn('id', $teachers->pluck('id'))
            ->orderBy('name')
            ->get();

        if ($missingTeachers->isNotEmpty()) {
            // Gabungkan lalu urutkan ulang dengan aturan jabatan yang sama
            // seperti form tambah SK, bukan nama saja.
            $positionOrder = collect($data['positionOptions'] ?? [])->mapWithKeys(
                fn ($position) => [mb_strtolower($position->name) => (int) $position->urutan]
            )->all();
            $ordering = app(DecreePositionOrdering::class);

            foreach ($missingTeachers as $teacher) {
                $data['currentPositions'][$teacher->id] ??= 'GTK';
                $data['currentPositionIds'][$teacher->id] ??= null;
            }

            $teachers = $teachers->concat($missingTeachers)
                ->sortBy(fn ($teacher) => $ordering->sortKeyWithMaster(
                    $data['currentPositions'][$teacher->id] ?? '',
                    (string) $teacher->name,
                    $positionOrder
                ))
                ->values();
        }

        return $view->with(array_merge($data, [
            'decree' => $decree,
            'isEdit' => true,
            // Waktu simpan terakhir di server; dipakai editor untuk menolak
            // draft lama yang akan mengosongkan isian.
            'savedAt' => $decree->updated_at?->toIso8601String() ?? session('decree_saved_at'),
            'canSelectSchool' => false,
            'selectedSchool' => $decree->school,
            'selectedSchoolId' => $decree->school_id,
            'selectedAyId' => $decree->academic_year_id,
            'autoWaliSubjects' => $this->autoWaliSubjectsFor($decree->school),
            'teachers' => $teachers,
            'currentAssignments' => $currentAssignments,
            'currentTasks' => $currentTasks,
            'printSettings' => $this->resolvePrintSettings($decree),
        ]));
    }

    public function update(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        $data = $request->validate([
            'decree_number' => 'required|string|max:100|unique:institution_decrees,decree_number,'.$decree->id,
            'decree_type' => 'required|string|max:50',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'academic_year_id' => 'required|exists:academic_years,id',
            'issued_date' => 'required|date',
            'effective_date' => 'required|date|after_or_equal:issued_date',
            'end_date' => 'nullable|date|after_or_equal:effective_date',
            'signed_by' => 'nullable|exists:users,id',
            'signed_position' => 'nullable|string|max:100',
            // Tidak wajib: form edit hanya menampilkan status sebagai badge.
            'status' => 'nullable|in:draft,active,archived',
        ]);

        // Form edit tidak selalu mengirim penandatangan; jangan hapus nilai lama.
        $data['signed_by'] = $data['signed_by'] ?? $decree->signed_by;
        $data = $this->defaultSigner($data, $decree->school_id);

        // Aktivasi/penonaktifan punya jalur sendiri (tombol) agar SK lain pada
        // sekolah + TA yang sama ikut diarsipkan. Nilai select status diabaikan.
        $data['status'] = $this->guardStatusTransition($decree, $data['status'] ?? $decree->status);

        // Rombel & penugasan terikat tahun ajaran. Mencegah matriks lama
        // menjadi yatim ketika TA diubah tanpa mengirim ulang matriks.
        if ((string) $decree->academic_year_id !== (string) $data['academic_year_id']
            && $decree->teachingAssignments()->exists()
            && ! $request->has('assignments_json')) {
            return back()->withInput()->with(
                'error',
                'Tahun ajaran tidak dapat diubah langsung karena SK sudah memiliki matriks. Ubah lewat Edit Matriks atau kosongkan penugasan terlebih dahulu.'
            );
        }

        $statusIgnored = $decree->status !== $data['status'];

        // Cadangan isi sebelum diubah: bila penyimpanan atau pengguna keliru,
        // isi SK dapat dikembalikan persis seperti sebelumnya.
        $this->simpanCadangan($decree, 'sebelum-perubahan');

        try {
            TransaksiKunci::jalankan(function () use ($decree, $data, $request) {
                $decree->update($data);

                $hasAssignments = $request->has('assignments_json');
                $hasTasks = $request->has('other_tasks_json');

                if ($hasAssignments || $hasTasks) {
                    $assignments = $hasAssignments
                        ? (json_decode((string) $request->input('assignments_json'), true) ?: [])
                        : null;
                    $tasks = $hasTasks
                        ? (json_decode((string) $request->input('other_tasks_json'), true) ?: [])
                        : null;

                    app(InstitutionDecreeMatrixService::class)->sync(
                        $decree,
                        $assignments,
                        $tasks,
                        $decree->school_id,
                        true,
                        // Kosongkan seluruh matriks hanya bila editor mengirim
                        // penanda allow_empty (tombol Kosongkan), bukan karena
                        // editor gagal memuat data.
                        allowEmpty: $request->boolean('allow_empty'),
                    );
                }

                if ($request->has('positions_json')) {
                    $this->_savePositionsFromJson($request, $decree->school_id);
                }
            });

            // Metadata bisa mengubah TA/sekolah; segarkan snapshot agar konsisten.
            // Tugas tambahan kiriman editor ikut dihitung agar GTK-nya tampil
            // walau tugasnya baru diketik di form ini.
            app(InstitutionDecreeMatrixService::class)->refreshSnapshot(
                $decree->fresh(),
                $request->has('other_tasks_json')
                    ? (json_decode((string) $request->input('other_tasks_json'), true) ?: [])
                    : null,
            );

            // Verifikasi hasil: pastikan isi yang dikirim benar-benar tersimpan.
            $payloadKirim = $this->payloadDariRequest($request);
            if ($payloadKirim !== null) {
                $tersimpan = app(InstitutionDecreeBackupService::class)->exportPayload($decree->fresh());
                $selisih = $this->selisihPayload($payloadKirim, $tersimpan);

                if ($selisih > 0) {
                    throw new \RuntimeException(
                        "{$selisih} isian tidak tersimpan (mungkin mapel, rombel, atau GTK tidak valid pada tahun ajaran SK ini). "
                        .'Data lain sudah tersimpan; periksa baris yang ditandai lalu simpan lagi.'
                    );
                }
            }

            // Cadangan sesudah perubahan: rujukan pemulihan paling baru.
            $this->simpanCadangan($decree->fresh(), 'setelah-perubahan');
            $successMessage = 'Surat Keputusan & matriks berhasil diperbarui.';
            if ($statusIgnored) {
                $successMessage .= ' Status tidak diubah dari sini — gunakan tombol Aktifkan/Nonaktifkan pada daftar SK.';
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $successMessage,
                    'data' => $decree->fresh(),
                ]);
            }

            return redirect()->route('user.institution-decrees.show', [
                'userId' => $userId, 'id' => $decree->id,
            ])->with('success', $successMessage)->with(
                'decree_saved_at',
                $decree->fresh()->updated_at?->toIso8601String()
            );
        } catch (\Throwable $e) {
            // Trace ikut dicatat: pesan "Indirect modification" dan sejenisnya
            // tidak menyebut baris mana yang gagal, sehingga tanpa trace
            // penyebabnya tidak bisa ditelusuri dari log produksi.
            Log::error('InstitutionDecree update failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'at' => $e->getFile().':'.$e->getLine(),
                'trace' => collect($e->getTrace())->take(8)->map(
                    fn ($t) => ($t['file'] ?? '?').':'.($t['line'] ?? '?').' '.($t['class'] ?? '').'::'.($t['function'] ?? '')
                )->all(),
            ]);

            $pesan = $e instanceof \RuntimeException && ! $e instanceof \DomainException
                ? $e->getMessage()
                : TransaksiKunci::pesanGagal($e, 'memperbarui');

            if ($request->wantsJson()) {
                return response()->json(['message' => $pesan], 500);
            }

            // Isian tetap di form (tidak dikosongkan) agar bisa disimpan ulang.
            return back()->withInput()->with('error', $pesan);
        }
    }

    /**
     * Payload matriks yang dikirim editor dalam bentuk payload cadangan.
     * Null bila permintaan tidak membawa matriks (mis. form metadata saja).
     */
    private function payloadDariRequest(Request $request): ?array
    {
        if (! $request->has('assignments_json') && ! $request->has('other_tasks_json')) {
            return null;
        }

        $assignments = json_decode((string) $request->input('assignments_json'), true) ?: [];
        $tasks = json_decode((string) $request->input('other_tasks_json'), true) ?: [];
        $positions = json_decode((string) $request->input('positions_json'), true) ?: [];

        // Hanya baris yang benar-benar punya jam dihitung, sama seperti sync().
        $bersih = [];
        foreach ((array) $assignments as $teacherId => $subjects) {
            foreach ((array) $subjects as $subjectId => $groups) {
                foreach ((array) $groups as $groupId => $value) {
                    $hours = is_array($value) ? (int) ($value['hours'] ?? 0) : (int) $value;
                    if ($hours > 0) {
                        $bersih[(string) $teacherId][(string) $subjectId][(string) $groupId] = $hours;
                    }
                }
            }
        }

        return [
            'assignments' => $bersih,
            'tasks' => array_values(array_filter((array) $tasks, fn ($task) => is_array($task))),
            'positions' => is_array($positions) ? $positions : [],
        ];
    }

    /**
     * Jumlah baris kiriman yang tidak ditemukan pada hasil simpan.
     * Jabatan tidak dihitung karena penyimpanannya lewat master GTK.
     */
    private function selisihPayload(array $dikirim, array $tersimpan): int
    {
        $selisih = 0;

        // Hasil simpan berupa selisih JAM (matriks), bukan peta per jam.
        // `assignments` export: [teacher][subject][group] => hours. Sisi
        // tersimpan dijumlahkan per hari: [teacher][subject] => [group => hours].
        $jamTersimpan = [];
        foreach ((array) ($tersimpan['assignments'] ?? []) as $teacherId => $subjects) {
            foreach ((array) $subjects as $subjectId => $groupHours) {
                foreach ((array) $groupHours as $groupId => $hours) {
                    $jamTersimpan[(string) $teacherId][(string) $subjectId][(string) $groupId] = (int) $hours;
                }
            }
        }

        foreach ($dikirim['assignments'] as $teacherId => $subjects) {
            foreach ($subjects as $subjectId => $groups) {
                foreach ($groups as $groupId => $hours) {
                    if (($jamTersimpan[$teacherId][$subjectId][$groupId] ?? null) !== (int) $hours) {
                        $selisih++;
                    }
                }
            }
        }

        // Kunci memakai task_code di KEDUA sisi + jumlah baris yang sama.
        // Sebelumnya tugas yang tersimpan diarsipkan sync() (decree_id null,
        // is_active false) sehingga hilang dari export dan editor tetap
        // mengirimnya; selisihnya juga dilaporkan sebagai isian tidak valid.
        // Tugas tanpa deklarasi `is_active` dibaca adalah aktif. Array biasa,
        // bukan Collection: $koleksi[$kunci]-- tidak mengubah isi Collection
        // dan memicu warning yang Laravel ubah menjadi ErrorException.
        $kunciTersimpan = [];
        foreach ($tersimpan['tasks'] as $task) {
            if (isset($task['is_active']) && ! $task['is_active']) {
                continue;
            }

            $kunci = $task['teacher_id'].'|'.($task['task_code'] ?? '').'|'.($task['study_group_id'] ?? '');
            $kunciTersimpan[$kunci] = ($kunciTersimpan[$kunci] ?? 0) + 1;
        }

        foreach ($dikirim['tasks'] as $task) {
            $kunci = ($task['teacher_id'] ?? '').'|'.($task['task_code'] ?? '').'|'.($task['study_group_id'] ?? '');
            if (($kunciTersimpan[$kunci] ?? 0) > 0) {
                $kunciTersimpan[$kunci]--;
            } else {
                $selisih++;
            }
        }

        return $selisih;
    }

    /**
     * Daftar cadangan (draft) isi SK.
     */
    public function backups(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with(['school', 'academicYear'])->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        $backups = InstitutionDecreeBackup::with('creator:id,name')
            ->where('decree_id', $decree->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        return view('institution-decrees.backups', [
            'decree' => $decree,
            'userId' => $userId,
            'backups' => $backups,
        ]);
    }

    /**
     * Pulihkan isi SK dari cadangan. Isi sebelum pemulihan dicadangkan lebih
     * dulu sehingga pemulihan bisa dibatalkan dengan memulihkan cadangan itu.
     */
    public function restoreBackup(Request $request, string $userId, string $id, string $backupId)
    {
        $decree = InstitutionDecree::findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        $backup = InstitutionDecreeBackup::where('decree_id', $decree->id)->findOrFail($backupId);

        try {
            $result = app(InstitutionDecreeBackupService::class)->restore($decree, $backup);
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree restore failed', [
                'decree_id' => $id,
                'backup_id' => $backupId,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', TransaksiKunci::pesanGagal($e, 'memulihkan cadangan'));
        }

        return redirect()->route('user.institution-decrees.show', [
            'userId' => $userId, 'id' => $decree->id,
        ])->with('success', sprintf(
            'Cadangan dipulihkan: %d penugasan, %d tugas tambahan.',
            $result['assignments_created'] + $result['assignments_updated'],
            $result['tasks_created'] + $result['tasks_updated'],
        ));
    }

    /**
     * Aktifkan SK. Untuk SK Pembagian Tugas, SK aktif lain pada sekolah +
     * tahun ajaran yang sama otomatis diarsipkan agar penugasan tidak ganda.
     */
    public function activate(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with('academicYear')->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        if ($decree->status === InstitutionDecree::STATUS_ACTIVE) {
            return $this->statusRedirect($request, $userId, $decree, false, 'SK ini sudah aktif.');
        }

        try {
            $result = app(InstitutionDecreeService::class)->activate($decree, $request->user());
            $decree->refresh();

            // Snapshot mengikuti status (aktif/arsip) supaya halaman & cetak konsisten.
            $matrixService = app(InstitutionDecreeMatrixService::class);
            $matrixService->refreshSnapshot($decree);

            $replaced = collect($result['replaced']);
            foreach ($replaced as $peer) {
                $matrixService->refreshSnapshot($peer->fresh());
            }

            $message = 'SK '.$decree->decree_number.' diaktifkan.';
            if ($replaced->isNotEmpty()) {
                $message .= ' SK yang digantikan dan kini diarsipkan: '
                    .$replaced->pluck('decree_number')->implode(', ').'.';
            }

            return $this->statusRedirect($request, $userId, $decree, true, $message);
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree activate failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return $this->statusRedirect($request, $userId, $decree, false, 'Gagal mengaktifkan SK.');
        }
    }

    /**
     * Nonaktifkan SK: dipindah ke Arsip tanpa menghapus data.
     */
    public function deactivate(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::with('academicYear')->findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        if ($decree->status !== InstitutionDecree::STATUS_ACTIVE) {
            return $this->statusRedirect($request, $userId, $decree, false, 'SK ini tidak sedang aktif.');
        }

        try {
            app(InstitutionDecreeService::class)->deactivate($decree, $request->user());
            $decree->refresh();
            app(InstitutionDecreeMatrixService::class)->refreshSnapshot($decree);

            return $this->statusRedirect(
                $request,
                $userId,
                $decree,
                true,
                'SK '.$decree->decree_number.' dinonaktifkan dan dipindah ke Arsip.'
            );
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree deactivate failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return $this->statusRedirect($request, $userId, $decree, false, 'Gagal menonaktifkan SK.');
        }
    }

    /**
     * Netralkan nilai status dari form agar aktivasi tetap lewat satu jalur
     * (tombol Aktifkan), sehingga SK lain pada sekolah + TA yang sama ikut
     * diarsipkan dan tidak ada dua SK aktif sekaligus.
     */
    private function guardStatusTransition(InstitutionDecree $decree, ?string $requested): ?string
    {
        $requested = in_array($requested, [
            InstitutionDecree::STATUS_DRAFT,
            InstitutionDecree::STATUS_ACTIVE,
            InstitutionDecree::STATUS_ARCHIVED,
        ], true) ? $requested : $decree->status;

        // Aktif -> draft/arsip berarti penonaktifan: pakai service (ada audit).
        if ($decree->status === InstitutionDecree::STATUS_ACTIVE
            && $requested !== InstitutionDecree::STATUS_ACTIVE) {
            app(InstitutionDecreeService::class)->deactivate($decree, auth()->user());

            return $decree->status;
        }

        // draft/arsip -> aktif: harus lewat tombol Aktifkan.
        if ($decree->status !== InstitutionDecree::STATUS_ACTIVE
            && $requested === InstitutionDecree::STATUS_ACTIVE) {
            return $decree->status;
        }

        return $requested;
    }

    private function statusRedirect(Request $request, string $userId, InstitutionDecree $decree, bool $ok, string $message)
    {
        $status = $ok ? 'success' : 'error';

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'data' => $decree->fresh(),
            ], $ok ? 200 : 422);
        }

        // Kembali ke halaman asal bila tersedia (daftar SK), selain itu ke detail.
        $previous = url()->previous();
        $redirect = str_contains((string) $previous, '/institution-decrees')
            ? back()
            : redirect()->route('user.institution-decrees.show', ['userId' => $userId, 'id' => $decree->id]);

        return $redirect->with($status, $message);
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $decree = InstitutionDecree::findOrFail($id);
        $this->assertDecreeAccess($request, $decree);

        try {
            TransaksiKunci::jalankan(function () use ($decree) {
                // Penugasan & tugas tambahan ikut terhapus lunak: riwayat guru
                // tetap tersimpan agar buku nilai TA lampau masih bisa dibuka.
                OtherTeacherTask::where('decree_id', $decree->id)->delete();
                TeachingAssignment::where('decree_id', $decree->id)->delete();
                $decree->delete();
            });

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Surat Keputusan berhasil dihapus.']);
            }

            return redirect()->route('user.institution-decrees.index', [
                'userId' => $userId,
            ])->with('success', 'Surat Keputusan berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree destroy failed', [
                'decree_id' => $id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Gagal menghapus Surat Keputusan.'], 500);
            }

            return back()->with('error', 'Gagal menghapus Surat Keputusan.');
        }
    }

    // ─────────────────────────────────────────────────────────────
    // IMPORT SK & MATRIKS
    // ─────────────────────────────────────────────────────────────

    public function importForm(Request $request, string $userId)
    {
        $isGlobal = canPermission('institution-decree-all-access');
        $schoolContextId = $request->attributes->get('schoolContextId');

        $selectedSchoolId = $isGlobal
            ? ($request->filled('school_id') ? $request->school_id : $schoolContextId)
            : $schoolContextId;

        $schools = $isGlobal
            ? School::orderBy('name')->get()
            : School::whereKey($schoolContextId)->get();

        $academicYears = AcademicYear::orderByDesc('name')->get();
        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : AcademicYear::active()->first()?->id;

        return view('institution-decrees.import', compact(
            'userId', 'schools', 'academicYears', 'selectedSchoolId', 'selectedAyId', 'isGlobal'
        ));
    }

    public function importTemplate(Request $request, string $userId)
    {
        $isGlobal = canPermission('institution-decree-all-access');
        $schoolContextId = $request->attributes->get('schoolContextId');

        $schoolId = $isGlobal
            ? ($request->filled('school_id') ? $request->school_id : $schoolContextId)
            : $schoolContextId;

        abort_if(! $schoolId, 422, 'Pilih satuan pendidikan terlebih dahulu.');
        $school = School::findOrFail($schoolId);
        $this->assertSchoolAccess($request, $schoolId);

        $ayId = $request->filled('academic_year_id') ? $request->academic_year_id : null;
        $ay = $ayId ? AcademicYear::find($ayId) : AcademicYear::active()->first();

        return (new InstitutionDecreeTemplateExport($school, $ay))->download();
    }

    public function importStore(Request $request, string $userId)
    {
        $isGlobal = canPermission('institution-decree-all-access');
        $schoolContextId = $request->attributes->get('schoolContextId');

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'school_id' => $isGlobal ? 'required|exists:schools,id' : 'nullable',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'update_existing' => 'nullable|boolean',
        ], [
            'file.required' => 'File Excel wajib diunggah.',
            'file.mimes' => 'File harus berformat .xlsx, .xls, atau .csv.',
        ]);

        $schoolId = $isGlobal ? $request->input('school_id') : $schoolContextId;

        abort_if(! $schoolId, 422, 'Tidak dapat menentukan satuan pendidikan.');
        $this->assertSchoolAccess($request, $schoolId);

        $school = School::findOrFail($schoolId);
        $ay = $request->filled('academic_year_id')
            ? AcademicYear::find($request->academic_year_id)
            : AcademicYear::active()->first();

        try {
            $result = (new InstitutionDecreeImport(
                $school,
                $ay,
                $request->boolean('update_existing'),
                $userId
            ))->import($request->file('file'));
        } catch (\Throwable $e) {
            Log::error('InstitutionDecree import failed', [
                'school_id' => $schoolId,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('user.institution-decrees.import-form', ['userId' => $userId])
                ->with('error', 'Gagal membaca file: '.$e->getMessage());
        }

        $created = $result['created'] ?? 0;
        $updated = $result['updated'] ?? 0;
        $errors = $result['errors'] ?? [];
        $warnings = $result['warnings'] ?? [];
        $assignmentCount = $result['assignments'] ?? 0;
        $taskCount = $result['tasks'] ?? 0;

        $message = "Import selesai: {$created} SK baru";
        if ($updated > 0) {
            $message .= ", {$updated} SK diperbarui";
        }
        $message .= " ({$assignmentCount} penugasan, {$taskCount} tugas tambahan).";

        if ($created === 0 && $updated === 0) {
            return redirect()
                ->route('user.institution-decrees.import-form', ['userId' => $userId])
                ->with('error', 'Tidak ada SK yang berhasil diimport.')
                ->with('import_errors', $errors)
                ->with('import_warnings', $warnings);
        }

        return redirect()
            ->route('user.institution-decrees.index', ['userId' => $userId])
            ->with('success', $message)
            ->with('import_errors', $errors)
            ->with('import_warnings', $warnings);
    }

    /**
     * Pilihan penandatangan SK: pemegang izin ditambah kepala sekolah pada
     * satuan pendidikan terpilih. Kepala sekolah sering tidak memegang izin
     * `decree.signer.certifiable`, sehingga tanpa penggabungan ini dropdown
     * penandatangan kosong padahal data induk sudah menetapkannya.
     */
    private function availableSigners(?string $schoolId = null): Collection
    {
        $signers = User::whereIn('id', usersHavingPermission('decree.signer.certifiable'))->get();

        $schools = $schoolId
            ? School::whereKey($schoolId)->get()
            : School::all();

        $leader = app(SchoolLeaderService::class);
        foreach ($schools as $school) {
            $principal = $leader->signerForSchool($school);
            if ($principal && ! $signers->contains('id', $principal->id)) {
                $signers = $signers->push($principal);
            }
        }

        return $signers->sortBy('name')->values();
    }

    /**
     * Bila formulir tidak memilih penandatangan, isi dengan kepala sekolah —
     * lalu user yang menyimpan — supaya SK selalu punya penandatangan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function defaultSigner(array $data, ?string $schoolId): array
    {
        if (! empty($data['signed_by'])) {
            return $data;
        }

        $school = $schoolId ? School::find($schoolId) : null;
        $signer = app(SchoolLeaderService::class)->signerForSchool($school) ?: auth()->user();

        if ($signer) {
            $data['signed_by'] = $signer->id;
        }

        return $data;
    }

    private function assertSchoolAccess(Request $request, string $schoolId): void
    {
        if (canPermission('institution-decree-all-access')) {
            return;
        }

        $contextId = $request->attributes->get('schoolContextId');

        if ($contextId === null || (string) $contextId !== (string) $schoolId) {
            abort(403, 'Akses ditolak.');
        }
    }

    private function assertDecreeAccess(Request $request, InstitutionDecree $decree): void
    {
        if (canPermission('institution-decree-all-access')) {
            return;
        }

        $contextId = $request->attributes->get('schoolContextId');

        if ($contextId === null) {
            abort_if($decree->school_id !== null, 403, 'Akses ditolak.');

            return;
        }

        abort_if((string) $decree->school_id !== (string) $contextId, 403, 'Akses ditolak.');
    }
}
