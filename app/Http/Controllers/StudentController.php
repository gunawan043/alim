<?php

namespace App\Http\Controllers;

use App\Events\StudentStatusChanged;
use App\Exports\StudentTemplateExport;
use App\Imports\StudentImport;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Province;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudentMutationIn;
use App\Models\StudentMutationOut;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\SchoolUnitService;
use App\Services\StudentEnrollmentService;
use App\Services\TahfidzAccess;
use App\Services\Uks\StudentHealthSyncService;
use App\Support\StudentOrder;
use App\Support\TransaksiKunci;
use App\Support\UserJabatan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $userId = request()->route('userId');
        $user = $request->user();
        // ARSIP: ?arsip=1 menampilkan data santri yang diarsipkan (soft delete).
        $showArchived = $request->boolean('arsip');
        $query = $showArchived
            ? Student::onlyTrashed()->with(['school', 'classHistories.studyGroup'])
            : Student::with(['school', 'classHistories.studyGroup']);

        // Scoped filter: only students belonging to the user's school context.
        // GTK asrama melihat seluruh santri satuan pendidikan asramanya (lihat
        // asrama di menu Asrama), bukan dibatasi penghuni asrama saja.
        $schoolId = $request->attributes->get('schoolContextId');
        $unitService = app(SchoolUnitService::class);
        if ($schoolId) {
            $unitService->scopeStudents($query, $schoolId);
        } elseif ($request->filled('school_id')) {
            $unitService->scopeStudents($query, $request->school_id);
        }
        // ARSIP PERIODE: filter tahun ajaran opsional + konteks rombel per periode.
        $academicYears = AcademicYear::orderByDesc('start_date')->orderByDesc('name')->get();
        $activeAcademicYearId = $academicYears->firstWhere('is_active', true)?->id;

        $rombelAyId = null;
        if ($request->filled('study_group_id')) {
            // ARSIP: keanggotaan rombel mengikuti TAHUN AJARAN rombel (bukan hanya
            // baris aktif) agar kelas pada TA lama tetap menampilkan anggotanya.
            $rombelAyId = StudyGroup::withoutGlobalScope('school_context')
                ->whereKey($request->study_group_id)
                ->value('academic_year_id');

            $query->whereHas('classHistories', fn ($q) => $q
                ->where('study_group_id', $request->study_group_id)
                ->when($rombelAyId, fn ($qq) => $qq->where('academic_year_id', $rombelAyId))
            );
        }

        // Filter tahun ajaran: menampilkan santri yang terdaftar pada periode tsb.
        // Tidak ada filter TA = seluruh santri (perilaku lama dipertahankan).
        $selectedAcademicYearId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : null;

        $effectiveAyId = $selectedAcademicYearId ?: $rombelAyId;
        if ($effectiveAyId) {
            $query->whereHas('classHistories', fn ($q) => $q->where('academic_year_id', $effectiveAyId));
        }

        // TA untuk kolom Rombel: TA terpilih → TA rombel → TA aktif.
        $rombelDisplayAyId = $selectedAcademicYearId ?: ($rombelAyId ?: $activeAcademicYearId);
        $isArchiveAy = $rombelDisplayAyId && $activeAcademicYearId
            && (string) $rombelDisplayAyId !== (string) $activeAcademicYearId;
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(fn ($sq) => $sq
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")
                ->orWhere('nis', 'like', "%{$q}%")
                ->orWhere('nik', 'like', "%{$q}%")
            );
        }
        if ($request->filled('gender')) {
            $query->where('gender', $request->gender);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('boarding_status')) {
            if ($request->boarding_status === '__none') {
                $query->whereNull('boarding_status');
            } else {
                $query->where('boarding_status', $request->boarding_status);
            }
        }
        if ($request->filled('province_code')) {
            $query->where('province_code', $request->province_code);
        }
        if ($request->filled('city_code')) {
            $query->where('city_code', $request->city_code);
        }
        if ($request->filled('religion')) {
            $query->where('religion', $request->religion);
        }
        if ($request->filled('entry_grade_level')) {
            $query->where('entry_grade_level', $request->entry_grade_level);
        }
        if ($request->filled('is_pip_eligible')) {
            $query->where('is_pip_eligible', $request->boolean('is_pip_eligible'));
        }
        if ($request->filled('profile_incomplete')) {
            $query->profileIncomplete();
        }
        if ($request->filled('entry_source')) {
            $query->where('entry_source', $request->entry_source);
        }
        if ($request->filled('grade_level_id')) {
            $query->whereHas('classHistories', fn ($q) => $q
                ->when($effectiveAyId, fn ($qq) => $qq->where('academic_year_id', $effectiveAyId), fn ($qq) => $qq->where('is_active', true))
                ->whereHas('studyGroup', fn ($sg) => $sg
                    ->where('grade_level_id', $request->grade_level_id)
                )
            );
        }
        if ($request->filled('alumni_filter')) {
            $alumniFilter = $request->alumni_filter;
            if ($alumniFilter === 'alumni') {
                $query->where('status', 'graduate');
            } elseif ($alumniFilter === 'non_alumni') {
                $query->where('status', '!=', 'graduate');
            }
        }

        $students = $query->preferredOrder()->paginate(20)->withQueryString();
        $schools = School::orderBy('name')->get();
        $provinces = Province::orderBy('name')->get();
        $gradeLevels = $schoolId
            ? GradeLevel::where('school_id', $schoolId)->orderBy('level')->get()
            : GradeLevel::orderBy('level')->get();

        // ── Stats (reusable base query with all active filters except pagination) ──
        $baseQuery = clone $query;

        // Get the raw count from the query (before clone messiness, rebuild from same filters)
        $isFilteredByClass = $request->filled('study_group_id');
        $activeAcademicYear = $activeAcademicYearId
            ? $academicYears->firstWhere('id', $activeAcademicYearId)
            : null;

        $statsQuery = $showArchived ? Student::onlyTrashed() : Student::query();
        if ($schoolId) {
            $unitService->scopeStudents($statsQuery, $schoolId);
        } elseif ($request->filled('school_id')) {
            $unitService->scopeStudents($statsQuery, $request->school_id);
        }
        // Statistik mengikuti filter sekolah yang sama dengan daftar.
        if ($request->filled('study_group_id')) {
            $statsQuery->whereHas('classHistories', fn ($q) => $q
                ->where('study_group_id', $request->study_group_id)
                ->when($rombelAyId, fn ($qq) => $qq->where('academic_year_id', $rombelAyId), fn ($qq) => $qq->where('is_active', true))
            );
        }
        // ARSIP PERIODE: statistik mengikuti TA yang dipilih.
        if ($selectedAcademicYearId) {
            $statsQuery->whereHas('classHistories', fn ($q) => $q->where('academic_year_id', $selectedAcademicYearId));
        }
        if ($request->filled('gender')) {
            $statsQuery->where('gender', $request->gender);
        }
        if ($request->filled('status')) {
            $statsQuery->where('status', $request->status);
        }
        if ($request->filled('province_code')) {
            $statsQuery->where('province_code', $request->province_code);
        }
        if ($request->filled('city_code')) {
            $statsQuery->where('city_code', $request->city_code);
        }
        if ($request->filled('religion')) {
            $statsQuery->where('religion', $request->religion);
        }
        if ($request->filled('entry_grade_level')) {
            $statsQuery->where('entry_grade_level', $request->entry_grade_level);
        }
        if ($request->filled('is_pip_eligible')) {
            $statsQuery->where('is_pip_eligible', $request->boolean('is_pip_eligible'));
        }

        $totalAll = (clone $statsQuery)->count();
        $totalActive = (clone $statsQuery)->where('status', 'active')->count();

        // Stats by rombel (for massal view)
        $byRombel = [];
        $distribusiPerTingkat = [];
        $overCapacityRombels = collect();
        $isCurrentRombelOverCapacity = false;

        if (! $request->filled('study_group_id')) {
            // Keanggotaan mengikuti TA yang ditampilkan (TA terpilih/TA aktif),
            // bukan sekadar baris aktif lintas periode.
            $isDisplayingActiveAy = ! $rombelDisplayAyId || ! $activeAcademicYearId
                || (string) $rombelDisplayAyId === (string) $activeAcademicYearId;

            $assignedInAY = StudentClassHistory::query()
                ->when($rombelDisplayAyId, fn ($q) => $q->where('academic_year_id', $rombelDisplayAyId))
                ->when($isDisplayingActiveAy, fn ($q) => $q->where('is_active', true))
                ->when($schoolId, fn ($q) => $q->whereHas('studyGroup', fn ($sg) => $sg->where('school_id', $schoolId)))
                ->pluck('student_id');

            $unassignedCount = (clone $statsQuery)
                ->whereNotIn('id', $assignedInAY)
                ->where('status', 'active')
                ->count();

            $inRombelCount = (clone $statsQuery)
                ->whereIn('id', $assignedInAY)
                ->where('status', 'active')
                ->count();

            $byRombel = [
                'unassigned' => $unassignedCount,
                'in_rombel' => $inRombelCount,
            ];

            // Distribusi per tingkat (massal view only) — mengikuti TA yang ditampilkan.
            $distribusiPerTingkat = StudentClassHistory::selectRaw('grade_levels.name as grade_name, COUNT(student_class_histories.id) as total')
                ->join('study_groups', 'study_groups.id', '=', 'student_class_histories.study_group_id')
                ->join('grade_levels', 'grade_levels.id', '=', 'study_groups.grade_level_id')
                ->when($rombelDisplayAyId, fn ($q) => $q->where('student_class_histories.academic_year_id', $rombelDisplayAyId))
                ->when($isDisplayingActiveAy, fn ($q) => $q->where('student_class_histories.is_active', true))
                ->when($schoolId, fn ($q) => $q->where('study_groups.school_id', $schoolId))
                ->groupBy('grade_levels.name')
                ->orderByRaw('CAST(grade_levels.name AS INTEGER) ASC')
                ->get();

            // ── Warning: rombel melebihi kapasitas (hanya untuk TA aktif) ──
            $showCapacityWarning = ! $rombelDisplayAyId || ! $activeAcademicYearId
                || (string) $rombelDisplayAyId === (string) $activeAcademicYearId;

            if ($showCapacityWarning) {
                $activeAyId = $schoolId
                    ? $activeAcademicYearId
                    : null;

                $activeHistoryCount = StudentClassHistory::selectRaw('study_group_id, COUNT(*) as cnt')
                    ->where('is_active', true)
                    ->when($activeAyId, fn ($q) => $q->where('academic_year_id', $activeAyId))
                    ->groupBy('study_group_id')
                    ->toBase();

                $overCapacityRombels = StudyGroup::with('gradeLevel')
                    ->select('study_groups.id', 'study_groups.name', 'study_groups.capacity', 'study_groups.school_id')
                    ->selectRaw('COUNT(student_class_histories.id) as student_count')
                    ->join('student_class_histories', 'student_class_histories.study_group_id', '=', 'study_groups.id')
                    ->where('student_class_histories.is_active', true)
                    ->when($schoolId, fn ($q) => $q->where('study_groups.school_id', $schoolId))
                    ->groupBy('study_groups.id', 'study_groups.name', 'study_groups.capacity', 'study_groups.school_id')
                    ->havingRaw('COUNT(student_class_histories.id) > study_groups.capacity')
                    ->orderByRaw('COUNT(student_class_histories.id) - study_groups.capacity DESC')
                    ->limit(10)
                    ->get();
            }
        }

        // Per-kelas stats (for rombel-filtered view)
        $studyGroup = null;
        $capacity = null;
        $inClass = null;
        if ($request->filled('study_group_id')) {
            $studyGroup = StudyGroup::with(['gradeLevel', 'homeroomTeacher', 'school'])->find($request->study_group_id);
            $capacity = $studyGroup?->capacity ?? 0;
            $isActiveRombelAy = ! $rombelAyId || ! $activeAcademicYearId
                || (string) $rombelAyId === (string) $activeAcademicYearId;

            $inClass = (clone $statsQuery)->whereHas('classHistories',
                fn ($q) => $q->where('study_group_id', $request->study_group_id)
                    ->when($isActiveRombelAy, fn ($qq) => $qq->where('is_active', true))
            )->count();
            // Cek apakah rombel ini melebihi kapasitas
            $isCurrentRombelOverCapacity = $inClass > $capacity;
        }

        // Mutation stats (bulan ini)
        $monthStart = now()->startOfMonth();
        $mutationInCount = StudentMutationIn::whereIn('status', ['approved', 'submitted'])
            ->whereDate('created_at', '>=', $monthStart)
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->count();
        $mutationOutCount = StudentMutationOut::whereIn('status', ['approved', 'submitted'])
            ->whereDate('created_at', '>=', $monthStart)
            ->when($schoolId, fn ($q) => $q->whereHas('student', fn ($sq) => $sq->where('school_id', $schoolId)))
            ->count();

        $showSchoolColumn = $user && (
            canPermission('super-admin-only')
            || canPermission('student-all-access')
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Super Admin', 'Pimpinan', 'Humas Personalia', 'Keuangan']))
        );

        $studentOrder = StudentOrder::resolve($request, $schoolId);
        $studentDirection = StudentOrder::resolveDirection($request);
        // Menetapkan urutan bawaan mengubah tampilan semua modul, jadi hanya
        // untuk pengelola data santri — bukan wali kelas atau petugas asrama.
        $canManageStudentOrder = $user && $this->hasBroadStudentAccess($user) && ! $user->isDormitoryUser();

        return view('students.index', compact(
            'students', 'schools', 'userId', 'showSchoolColumn',
            'totalAll', 'totalActive',
            'byRombel', 'studyGroup', 'capacity', 'inClass',
            'distribusiPerTingkat', 'isFilteredByClass',
            'provinces', 'overCapacityRombels', 'isCurrentRombelOverCapacity',
            'gradeLevels', 'mutationInCount', 'mutationOutCount',
            'academicYears', 'selectedAcademicYearId', 'rombelDisplayAyId', 'activeAcademicYearId', 'isArchiveAy',
            'showArchived', 'studentOrder', 'studentDirection', 'canManageStudentOrder',
        ))->with([
            'isDormitoryUser' => optional($request->user())->isDormitoryUser() && ! optional($request->user())->isHomeroomTeacher(),
            // Departemen divalidasi hanya-baca: tombol tambah/impor/ubah
            // tidak ditampilkan, dan server tetap menolak bila dipaksa.
            'readOnlySumberDaya' => $user ? app(TahfidzAccess::class)->isReadOnlyDepartement($user) : false,
        ]);
    }

    /**
     * Simpan urutan daftar santri pilihan admin sebagai bawaan sekolah.
     * Berlaku untuk seluruh modul karena semua daftar memakai scope
     * Student::preferredOrder().
     */
    public function saveOrderDefault(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');
        abort_unless($schoolId, 403, 'Urutan santri disimpan per satuan pendidikan.');

        $validated = $request->validate([
            'order' => ['required', Rule::in(StudentOrder::ALLOWED)],
        ]);

        StudentOrder::saveDefault($schoolId, $validated['order']);

        return back()->with('success', 'Urutan daftar santri disimpan untuk sekolah ini ('.StudentOrder::label($validated['order']).').');
    }

    /**
     * Wali kelas (tanpa akses administratif penuh) tidak boleh melakukan
     * aksi struktural: tambah santri, arsip/pulihkan, ubah status lifecycle.
     */
    private function abortIfLimitedHomeroom(Request $request): void
    {
        $user = $request->user();

        if ($user && ! $this->hasBroadStudentAccess($user) && $user->isHomeroomTeacher()) {
            abort(403, 'Wali kelas hanya dapat memperbarui data santri di kelasnya.');
        }
    }

    public function create(Request $request)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfLimitedHomeroom($request);
        $this->abortIfOperationalMasterEdit($request);
        $userId = request()->route('userId');
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId) {
            $schools = School::where('id', $schoolId)->get();
        } else {
            $schools = School::orderBy('name')->get();
        }

        return view('students.create', compact('schools', 'userId'));
    }

    public function store(Request $request)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfLimitedHomeroom($request);
        $this->abortIfOperationalMasterEdit($request);
        // Scoped: enforce school_id from context
        $schoolId = $request->attributes->get('schoolContextId');

        $data = $request->validate([
            'school_id' => $schoolId ? 'sometimes|exists:schools,id' : 'required|exists:schools,id',
            // NISN boleh kosong (santri pindahan) dan dilengkapi kemudian.
            'nisn' => 'nullable|string|max:20|unique:students,nisn',
            'nis' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nis')->where('school_id', $schoolId ?? $request->input('school_id'))],
            'nik' => 'nullable|string|max:30|unique:students,nik',
            'no_kk' => 'nullable|string|max:30',
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'gender' => 'required|in:L,P',
            'birth_place' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'religion' => 'nullable|string|max:50',
            'special_needs' => 'nullable|in:tidak,fisik,intelektual,mental,sosial',
            // Alamat
            'address' => 'nullable|string',
            'rt' => 'nullable|string|max:5',
            'rw' => 'nullable|string|max:5',
            'hamlet' => 'nullable|string|max:100',
            'province_code' => 'nullable|string|max:2',
            'city_code' => 'nullable|string|max:4',
            'district_code' => 'nullable|string|max:7',
            'village_code' => 'nullable|string|max:10',
            'postal_code' => 'nullable|string|max:10',
            // Kontak
            'phone' => 'nullable|string|max:20',
            'mobile_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            // Tempat tinggal
            'residence_type' => 'nullable|in:milik_orangtua,sewa,asrama,panti,lainnya',
            'boarding_status' => 'nullable|in:boarding,non_boarding',
            'transportation' => 'nullable|in:jalan_kaki,sepeda,motor,mobil,angkutan_umum,antar_jemput',
            'distance_to_school' => 'nullable|numeric|min:0',
            // Kesehatan
            'height' => 'nullable|integer|min:0',
            'weight' => 'nullable|integer|min:0',
            'head_circumference' => 'nullable|integer|min:0',
            'sibling_count' => 'nullable|integer|min:0',
            // Ayah
            'father_name' => 'nullable|string|max:255',
            'father_birth_year' => 'nullable|integer|min:1900|max:2030',
            'father_education' => 'nullable|string|max:50',
            'father_occupation' => 'nullable|string|max:100',
            'father_income' => 'nullable|numeric|min:0',
            'father_nik' => 'nullable|string|max:30',
            // Ibu
            'mother_name' => 'nullable|string|max:255',
            'mother_birth_year' => 'nullable|integer|min:1900|max:2030',
            'mother_education' => 'nullable|string|max:50',
            'mother_occupation' => 'nullable|string|max:100',
            'mother_income' => 'nullable|numeric|min:0',
            'mother_nik' => 'nullable|string|max:30',
            // Wali
            'guardian_name' => 'nullable|string|max:255',
            'guardian_birth_year' => 'nullable|integer|min:1900|max:2030',
            'guardian_education' => 'nullable|string|max:50',
            'guardian_occupation' => 'nullable|string|max:100',
            'guardian_income' => 'nullable|numeric|min:0',
            'guardian_nik' => 'nullable|string|max:30',
            // Pendaftaran
            'child_number' => 'nullable|integer|min:0',
            'previous_school' => 'nullable|string|max:255',
            'entry_date' => 'nullable|date',
            'entry_grade_level' => 'nullable|integer|min:1|max:15',
            'skhun' => 'nullable|string|max:50',
            'ujian_national_number' => 'nullable|string|max:50',
            'certificate_number' => 'nullable|string|max:50',
            'birth_certificate_number' => 'nullable|string|max:50',
            // PIP/KIP/KPS
            'is_kps_receiver' => 'boolean',
            'kps_number' => 'nullable|string|max:50',
            'is_kip_receiver' => 'boolean',
            'kip_number' => 'nullable|string|max:50',
            'kip_name' => 'nullable|string|max:255',
            'kks_number' => 'nullable|string|max:50',
            'is_pip_eligible' => 'boolean',
            'pip_reason' => 'nullable|string',
            // Bank
            'bank_name' => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_name' => 'nullable|string|max:255',
            // Status
            'status' => 'nullable|in:active,inactive,graduate,dropped,transfer_in,transfer_out',
            'graduation_year' => 'nullable|integer|min:1900|max:2100',
            'graduation_date' => 'nullable|date',
            'photo_path' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        // Satuan pendidikan aktif selalu menjadi pemilik data.
        if ($schoolId) {
            $data['school_id'] = $schoolId;
        }

        $this->markArabicNameReviewed($data, $request);

        // Handle photo upload
        if ($request->hasFile('photo_path')) {
            $path = $request->file('photo_path')->store('students/photos', 'public');
            $data['photo_path'] = $path;
        }

        $student = Student::create($data);

        // Jalur masuk non-mutasi tetap harus tercatat asal-usulnya.
        app(StudentEnrollmentService::class)->recordEntry(
            $student,
            StudentEnrollmentService::SOURCE_MANUAL,
            $student->entry_date?->toDateString(),
            $request->user()?->id,
            ['status' => $student->status],
        );

        if ($request->hasAny(['height', 'weight', 'head_circumference'])) {
            app(StudentHealthSyncService::class)->sync($student);
        }

        return redirect()->route('user.students.show', ['userId' => $request->route('userId'), 'santriUuid' => $student->id])
            ->with('success', 'Data siswa berhasil disimpan.');
    }

    public function show(Request $request, string $userId, string $santriUuid)
    {
        \Log::info("STUDENT_SHOW_CONTROLLER: uuid={$santriUuid}");
        $userId = $request->route('userId');
        $user = $request->user();
        $student = Student::withoutGlobalScope('school_context')
            ->with([
                'school', 'province', 'city', 'district', 'village',
                'classHistories.studyGroup.gradeLevel',
                'classHistories.academicYear',
                'achievements.academicYear',
                'achievements.coach',
                'mahroms' => function ($q) {
                    $q->orderByDesc('is_primary')
                        ->orderBy('relationship')
                        ->orderBy('name');
                },
            ])->findOrFail($santriUuid);

        $this->authorizeStudentAccess($request, $student);

        // User asrama: kepemilikan satuan pendidikan sudah diperiksa
        // authorizeStudentAccess(); seluruh santri sekolahnya boleh dibuka.

        $isDormitoryUser = optional($user)->isDormitoryUser() && ! optional($user)->isHomeroomTeacher();
        $readOnlySumberDaya = $user ? app(TahfidzAccess::class)->isReadOnlyDepartement($user) : false;

        return view('students.show', compact('student', 'userId'))
            ->with('isDormitoryUser', $isDormitoryUser)
            ->with('readOnlySumberDaya', $readOnlySumberDaya);
    }

    public function edit(Request $request, string $userId, string $santriUuid)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfOperationalMasterEdit($request);
        \Log::info("STUDENT_EDIT_CONTROLLER: uuid={$santriUuid}");
        $userId = $request->route('userId');
        $student = Student::withoutGlobalScope('school_context')->findOrFail($santriUuid);
        $this->authorizeStudentAccess($request, $student);
        $schoolId = $request->attributes->get('schoolContextId');
        $schools = $schoolId
            ? School::where('id', $schoolId)->get()
            : School::orderBy('name')->get();

        return view('students.edit', compact('student', 'schools', 'userId'));
    }

    public function update(Request $request, string $userId, string $santriUuid)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfOperationalMasterEdit($request);
        $schoolId = $request->attributes->get('schoolContextId');
        $student = Student::withoutGlobalScope('school_context')->findOrFail($santriUuid);
        $this->authorizeStudentAccess($request, $student);

        $data = $request->validate([
            'school_id' => 'required|exists:schools,id',
            // NISN & NIK: nilai sama dengan milik sendiri lolos (ignore $santriUuid).
            'nisn' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nisn')->ignore($santriUuid)],
            // NIS unik per sekolah; pakai sekolah efektif (bukan input mentah)
            // agar form yang mengirim school_id lain tidak menolak NIS sendiri.
            'nis' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nis')->where('school_id', $schoolId ?? $student->school_id)->ignore($santriUuid)],
            'nik' => ['nullable', 'string', 'max:30', Rule::unique('students', 'nik')->ignore($santriUuid)],
            'no_kk' => 'nullable|string|max:30',
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'gender' => 'required|in:L,P',
            'birth_place' => 'nullable|string|max:100',
            'birth_date' => 'nullable|date',
            'religion' => 'nullable|string|max:50',
            'special_needs' => 'nullable|in:tidak,fisik,intelektual,mental,sosial',
            'address' => 'nullable|string',
            'rt' => 'nullable|string|max:5',
            'rw' => 'nullable|string|max:5',
            'hamlet' => 'nullable|string|max:100',
            'province_code' => 'nullable|string|max:2',
            'city_code' => 'nullable|string|max:4',
            'district_code' => 'nullable|string|max:7',
            'village_code' => 'nullable|string|max:10',
            'postal_code' => 'nullable|string|max:10',
            'phone' => 'nullable|string|max:20',
            'mobile_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'residence_type' => 'nullable|in:milik_orangtua,sewa,asrama,panti,lainnya',
            'boarding_status' => 'nullable|in:boarding,non_boarding',
            'transportation' => 'nullable|in:jalan_kaki,sepeda,motor,mobil,angkutan_umum,antar_jemput',
            'distance_to_school' => 'nullable|numeric|min:0',
            'height' => 'nullable|integer|min:0',
            'weight' => 'nullable|integer|min:0',
            'head_circumference' => 'nullable|integer|min:0',
            'sibling_count' => 'nullable|integer|min:0',
            'father_name' => 'nullable|string|max:255',
            'father_birth_year' => 'nullable|integer|min:1900|max:2030',
            'father_education' => 'nullable|string|max:50',
            'father_occupation' => 'nullable|string|max:100',
            'father_income' => 'nullable|numeric|min:0',
            'father_nik' => 'nullable|string|max:30',
            'mother_name' => 'nullable|string|max:255',
            'mother_birth_year' => 'nullable|integer|min:1900|max:2030',
            'mother_education' => 'nullable|string|max:50',
            'mother_occupation' => 'nullable|string|max:100',
            'mother_income' => 'nullable|numeric|min:0',
            'mother_nik' => 'nullable|string|max:30',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_birth_year' => 'nullable|integer|min:1900|max:2030',
            'guardian_education' => 'nullable|string|max:50',
            'guardian_occupation' => 'nullable|string|max:100',
            'guardian_income' => 'nullable|numeric|min:0',
            'guardian_nik' => 'nullable|string|max:30',
            'child_number' => 'nullable|integer|min:0',
            'previous_school' => 'nullable|string|max:255',
            'entry_date' => 'nullable|date',
            'entry_grade_level' => 'nullable|integer|min:1|max:15',
            'skhun' => 'nullable|string|max:50',
            'ujian_national_number' => 'nullable|string|max:50',
            'certificate_number' => 'nullable|string|max:50',
            'birth_certificate_number' => 'nullable|string|max:50',
            'is_kps_receiver' => 'boolean',
            'kps_number' => 'nullable|string|max:50',
            'is_kip_receiver' => 'boolean',
            'kip_number' => 'nullable|string|max:50',
            'kip_name' => 'nullable|string|max:255',
            'kks_number' => 'nullable|string|max:50',
            'is_pip_eligible' => 'boolean',
            'pip_reason' => 'nullable|string',
            'bank_name' => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_name' => 'nullable|string|max:255',
            'status' => 'nullable|in:active,inactive,graduate,dropped,transfer_in,transfer_out',
            'graduation_year' => 'nullable|integer|min:1900|max:2100',
            'graduation_date' => 'nullable|date',
            'photo_path' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_photo' => 'nullable|boolean',
        ], [
            'nisn.unique' => 'NISN sudah dipakai santri lain.',
            'nis.unique' => 'NIS sudah dipakai santri lain di sekolah ini.',
            'nik.unique' => 'NIK sudah dipakai santri lain.',
            'name.required' => 'Nama lengkap wajib diisi.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'school_id.required' => 'Sekolah wajib dipilih.',
            'email.email' => 'Format email tidak valid.',
            'photo_path.image' => 'File foto harus berupa gambar.',
            'photo_path.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'photo_path.max' => 'Ukuran foto maksimal 2 MB.',
        ]);

        // Jangan izinkan form memindahkan santri ke sekolah lain.
        if ($schoolId) {
            $data['school_id'] = $schoolId;
        }

        // Hanya tinjau ulang nama Arab bila memang dikirim oleh form; bila
        // field tidak terkirim, status review yang sudah ada jangan ditimpa.
        if ($request->exists('name_ar')) {
            $this->markArabicNameReviewed($data, $request);
        }

        // Handle photo upload
        if ($request->hasFile('photo_path')) {
            $path = $request->file('photo_path')->store('students/photos', 'public');
            $data['photo_path'] = $path;
        }
        // Remove photo
        if ($request->boolean('remove_photo')) {
            $data['photo_path'] = null;
        }

        $previousStatus = $student->getOriginal('status');

        // Wali kelas (tanpa akses administratif) tidak boleh mengubah status lifecycle.
        if (! $this->hasBroadStudentAccess($request->user()) && $request->user()?->isHomeroomTeacher()) {
            $data['status'] = $student->status;
            unset($data['graduation_year'], $data['graduation_date']);
        }

        $oldPhotoPath = $student->photo_path;

        // Satu transaksi: update data + sinkron kesehatan + event lifecycle.
        // Tanpa ini, kegagalan di sinkronisasi kesehatan/event membuat data
        // sudah tersimpan setengah jalan dan error muncul ke pengguna.
        TransaksiKunci::jalankan(function () use ($request, $student, $data, $previousStatus) {
            $student->update($data);
            if ($request->hasAny(['height', 'weight', 'head_circumference'])) {
                app(StudentHealthSyncService::class)->sync($student);
            }

            if ($previousStatus !== $student->status) {
                StudentStatusChanged::dispatch($student, [
                    'previous_status' => $previousStatus,
                    'new_status' => $student->status,
                    'actor_id' => $request->user()?->id,
                    'graduation_date' => $data['graduation_date'] ?? $student->graduation_date?->toDateString(),
                    'graduation_year' => $data['graduation_year'] ?? $student->graduation_year,
                ]);
            }

            return true;
        });

        // Hapus foto lama setelah data benar-benar tersimpan.
        if ($oldPhotoPath && $oldPhotoPath !== $student->photo_path) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        return redirect()->route('user.students.show', ['userId' => $request->route('userId'), 'santriUuid' => $student->id])
            ->with('success', 'Data siswa berhasil diperbarui.');
    }

    /**
     * Arsipkan data santri (soft delete).
     *
     * Data santri tidak pernah dihapus permanen: riwayat rombel, mutasi, nilai,
     * kehadiran, dan audit tetap tersimpan, dan data dapat dipulihkan kembali.
     * Foto juga tidak dihapus agar ikut pulih bersama datanya.
     */
    public function destroy(Request $request, string $userId, string $santriUuid)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfLimitedHomeroom($request);
        $userId = $request->route('userId');
        $student = Student::withoutGlobalScope('school_context')->findOrFail($santriUuid);
        $this->authorizeStudentAccess($request, $student);

        $student->delete();

        return redirect()->route('user.students.index', ['userId' => $userId, 'arsip' => 1])
            ->with('success', 'Data santri diarsipkan. Riwayatnya tetap tersimpan dan dapat dipulihkan.');
    }

    /**
     * Pulihkan data santri dari arsip.
     */
    public function restore(Request $request, string $userId, string $santriUuid)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfLimitedHomeroom($request);
        $userId = $request->route('userId');
        $student = Student::withoutGlobalScope('school_context')->withTrashed()->findOrFail($santriUuid);
        $this->authorizeStudentAccess($request, $student);

        if (! $student->trashed()) {
            return redirect()->route('user.students.show', ['userId' => $userId, 'santriUuid' => $student->id])
                ->with('info', 'Data santri ini tidak berada di arsip.');
        }

        $student->restore();

        return redirect()->route('user.students.show', ['userId' => $userId, 'santriUuid' => $student->id])
            ->with('success', 'Data santri berhasil dipulihkan dari arsip.');
    }

    // ─── Import via Excel ───────────────────────────────────────────────

    public function importForm(Request $request, string $userId)
    {
        $this->abortIfLimitedHomeroom($request);
        $this->abortIfDormitoryUser($request);
        $currentUser = $request->user();
        if (! $currentUser || (int) $currentUser->id !== (int) $userId) {
            abort(403, 'Unauthorized');
        }

        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId) {
            $schools = School::where('id', $schoolId)->get();
        } else {
            $schools = School::orderBy('name')->get();
        }

        $studyGroups = collect();
        if ($schoolId) {
            $activeYear = AcademicYear::where('is_active', true)->first();
            $studyGroups = StudyGroup::with(['gradeLevel', 'school'])
                ->where('school_id', $schoolId)
                ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id))
                ->orderBy('name')
                ->get()
                ->map(function ($sg) {
                    $sg->studentCount = StudentClassHistory::where('study_group_id', $sg->id)
                        ->where('is_active', true)
                        ->count();

                    return $sg;
                });
        }

        $studyGroupId = $request->get('study_group_id');

        $importResult = null;
        if ($request->filled('import_token')) {
            $importResult = Cache::pull('student-import-result:'.$userId.':'.$request->input('import_token'));
        }

        return view('students.import', compact('userId', 'schools', 'studyGroups', 'studyGroupId', 'importResult'));
    }

    public function importProcess(Request $request, string $userId)
    {
        $this->abortIfDormitoryUser($request);
        $this->abortIfLimitedHomeroom($request);
        // Auth check
        $currentUser = $request->user();
        \Log::info('[IMPORT-PROCESS] START userId='.$userId.' currentUser='.($currentUser?->id ?? 'NULL'));

        if (! $currentUser || (int) $currentUser->id !== (int) $userId) {
            \Log::warning('[IMPORT-PROCESS] Auth failed — abort 403');
            abort(403, 'Unauthorized');
        }

        \Log::info('[IMPORT-PROCESS] Auth passed — file='.($request->file('file')?->getClientOriginalName() ?? 'MISSING'));

        $validated = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
            'school_id' => 'nullable|exists:schools,id',
            'study_group_id' => 'nullable|exists:study_groups,id',
        ]);
        \Log::info('[IMPORT-PROCESS] Validation passed');

        $schoolId = $request->attributes->get('schoolContextId') ?? $request->input('school_id');

        \Log::info('[IMPORT-PROCESS] schoolId='.($schoolId ?? 'NULL')
            .' studyGroupId='.($request->input('study_group_id') ?? 'NULL')
            .' fileName='.($request->file('file')?->getClientOriginalName() ?? 'NULL'));

        if (! $schoolId) {
            \Log::warning('[IMPORT-PROCESS] No schoolId — redirecting');

            return redirect()
                ->route('user.students.import-form', ['userId' => $userId])
                ->with('error', 'Tidak dapat menentukan sekolah.');
        }

        $studyGroupId = $request->input('study_group_id');

        $storedPath = null;

        try {
            \Log::info('[IMPORT-PROCESS] Creating StudentImport...');
            $import = new StudentImport($schoolId, $studyGroupId);

            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();

            // Paksa extension .xlsx agar PhpSpreadsheet bisa detect type
            $storedPath = $file->storeAs('imports', 'temp_import_'.Str::uuid().'.xlsx', 'local');
            $fullPath = storage_path('app/'.$storedPath);
            \Log::info("[IMPORT-PROCESS] originalName={$originalName} stored={$fullPath}");

            if (! file_exists($fullPath)) {
                throw new \Exception("File gagal disimpan: {$fullPath}");
            }

            // Opsional: pastikan file readable
            if (! is_readable($fullPath)) {
                throw new \Exception("File tidak bisa dibaca (permission): {$fullPath}");
            }

            \Log::info('[IMPORT-PROCESS] Calling Excel::import...');
            Excel::import($import, $fullPath);
            \Log::info('[IMPORT-PROCESS] Excel::import done');

            $created = $import->getSuccessCount();
            $updated = $import->getUpdatedCount();
            $errors = $import->getErrors();
            $duplicates = $import->getDuplicates();
            $mahromCreated = $import->getMahromCount();

            \Log::info("[IMPORT-PROCESS] Results: created={$created}, updated={$updated}, errors=".count($errors).', duplicates='.count($duplicates));

            $result = [
                'created' => $created,
                'updated' => $updated,
                'updated_rows' => array_slice($import->getUpdated(), 0, 50),
                'errors' => array_slice($errors, 0, 50),
                'duplicates' => array_slice($duplicates, 0, 50),
                'error_count' => count($errors),
                'duplicate_count' => count($duplicates),
                'mahrom_created' => $mahromCreated,
                'total' => $created + $updated + count($errors) + count($duplicates),
            ];

            $token = (string) Str::uuid();
            Cache::put('student-import-result:'.$userId.':'.$token, $result, now()->addMinutes(30));

            return redirect()
                ->route('user.students.import-form', [
                    'userId' => $userId,
                    'import_token' => $token,
                ])
                ->with('import_result', $result);
        } catch (\Throwable $e) {
            \Log::error('[IMPORT-PROCESS] OUTER EXCEPTION: '.$e->getMessage().' | '.$e->getFile().':'.$e->getLine());

            return redirect()
                ->route('user.students.import-form', ['userId' => $userId])
                ->with('error', 'Gagal import: file tidak dapat diproses. Pastikan memakai template terbaru (.xlsx) dan kolom wajib terisi.');
        } finally {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
        }
    }

    public function downloadTemplate(Request $request, string $userId)
    {
        $currentUser = $request->user();
        if (! $currentUser || (int) $currentUser->id !== (int) $userId) {
            abort(403, 'Unauthorized');
        }

        $schoolId = $request->attributes->get('schoolContextId');
        $filename = 'template_import_santri_'.date('Ymd').'.xlsx';

        return Excel::download(new StudentTemplateExport($schoolId), $filename);
    }

    public function findStudent(Request $request)
    {
        $q = $request->get('q', '');
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $schoolId = $request->attributes->get('schoolContextId');
        $isGlobalView = $request->attributes->get('isGlobalView') === true;

        $students = Student::withoutGlobalScope('school_context')
            ->where('status', 'active')
            ->when($schoolId && ! $isGlobalView, fn ($query) => $query->where('school_id', $schoolId))
            ->where(fn ($sq) => $sq
                ->where('name', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")
            )
            ->limit(20)
            ->get(['id', 'name', 'nisn', 'gender', 'birth_place', 'birth_date', 'address']);

        return response()->json($students->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'nisn' => $s->nisn,
            'gender' => $s->gender,
            'gender_text' => $s->gender_text,
            'birth_place' => $s->birth_place,
            'birth_date' => $s->birth_date?->format('d/m/Y'),
            'address' => $s->address,
        ]));
    }

    /**
     * Pertahanan tambahan: tolak user asrama (admin/kepala/staf asrama) dari
     * aksi tulis terkait data Santri. Hanya CRUD Mahrom yang diizinkan.
     */
    /**
     * Input manual nama Arab dianggap sudah ditinjau (approved).
     *
     * @param  array<string, mixed>  $data
     */
    private function markArabicNameReviewed(array &$data, Request $request): void
    {
        if (! array_key_exists('name_ar', $data)) {
            return;
        }

        $filled = filled($data['name_ar'] ?? null);

        $data['name_ar_status'] = $filled ? 'approved' : null;
        $data['name_ar_reviewed_at'] = $filled ? now() : null;
        $data['name_ar_reviewed_by'] = $filled ? $request->user()?->id : null;
    }

    /**
     * Batasi akses data santri ke satuan pendidikan pengguna (kecuali global view).
     */
    /**
     * Unit operasional tidak boleh mengubah data induk santri.
     *
     * Pengecualian: Tata Usaha (kepala/staf TU) tetap boleh menambah dan
     * mengubah data induk santri meskipun ditempatkan di unit operasional
     * (mis. SMP & SMA IT Putra). Tanpa pengecualian ini TU unit operasional
     * ditolak 403 saat menambah/mengedit santri.
     */
    private function abortIfOperationalMasterEdit(Request $request): void
    {
        $schoolId = $request->attributes->get('schoolContextId');

        if (! $schoolId || ! app(SchoolUnitService::class)->isOperational($schoolId)) {
            return;
        }

        if (UserJabatan::hasAnyLoose($request->user(), [
            'kepala tata usaha',
            'kepala staf tata usaha',
            'tata usaha',
            'staf tata usaha',
        ])) {
            return;
        }

        abort(403, 'Data induk santri hanya dapat diubah oleh satuan pendidikan induk.');
    }

    private function authorizeStudentAccess(Request $request, Student $student): void
    {
        $schoolContextId = $request->attributes->get('schoolContextId');
        $isGlobalView = $request->attributes->get('isGlobalView') === true;

        if ($schoolContextId && ! $isGlobalView) {
            $unitService = app(SchoolUnitService::class);
            $isOwner = (string) $student->school_id === (string) $schoolContextId;
            $hasOperationalPlacement = $unitService->isOperational($schoolContextId)
                && $student->classHistories()
                    ->where('is_active', true)
                    ->whereHas('studyGroup', fn ($q) => $q->where('school_id', $schoolContextId))
                    ->exists();

            if (! $isOwner && ! $hasOperationalPlacement) {
                abort(404, 'Data santri tidak ditemukan pada satuan pendidikan Anda.');
            }
        }

        $user = $request->user();

        if (! $user) {
            return;
        }

        // Wali kelas hanya boleh mengelola santri di rombel yang diwalikan.
        // Admin/struktural tetap memiliki akses penuh sesuai kebijakan lama.
        if (! $this->hasBroadStudentAccess($user) && $user->isHomeroomTeacher()) {
            abort_unless(
                $user->isHomeroomTeacherOf($student),
                403,
                'Anda hanya dapat mengelola data santri di kelas yang Anda walikan.'
            );
        }
    }

    /**
     * Akses penuh ke data santri (semua kelas): admin sistem, super admin,
     * pemegang izin student-all-access, atau jabatan struktural terkait.
     */
    private function hasBroadStudentAccess(User $user): bool
    {
        if ($user->isSystemAdmin() || $user->isSuperAdmin()) {
            return true;
        }

        if (canPermission('student-all-access')) {
            return true;
        }

        if ($user->hasAnyRole(['Pimpinan', 'Humas Personalia', 'Keuangan'])) {
            return true;
        }

        // Pimpinan satuan pendidikan dan TU mengelola data induk santri
        // (termasuk impor). Tanpa ini, Waka yang merangkap wali kelas
        // diperlakukan sebagai wali kelas terbatas dan impor ditolak 403.
        return UserJabatan::hasAnyLoose($user, [
            'kepala satuan pendidikan',
            'wakil kepala satuan pendidikan',
            'kepala sekolah',
            'wakil kepala sekolah',
            'waka',
            'kepala tata usaha',
            'tata usaha',
            'koordinator kesiswaan',
        ]);
    }

    private function abortIfDormitoryUser(Request $request): void
    {
        $user = $request->user();

        // Departemen Tahfidz melihat data santri seluruh satuan pendidikan
        // sebagai referensi saja; mengubah/mengimpor tetap wewenang sekolah.
        if ($user && app(TahfidzAccess::class)->isReadOnlyDepartement($user)) {
            abort(403, 'Departemen Tahfidz hanya dapat melihat data santri. Perubahan data dilakukan oleh satuan pendidikan masing-masing.');
        }

        // Wali kelas yang juga memegang role asrama tetap boleh mengelola
        // data santri di kelasnya (scope ditegakkan di authorizeStudentAccess).
        // Pimpinan satuan pendidikan yang merangkap kepala asrama juga tetap
        // boleh — jabatan sekolahnya yang menjadi acuan, bukan role asrama.
        if ($user && method_exists($user, 'isDormitoryUser') && $user->isDormitoryUser()
            && ! $user->isHomeroomTeacher()
            && ! UserJabatan::isSchoolLeader($user)) {
            abort(403, 'Akun asrama tidak diizinkan mengelola data Santri. Hanya data Mahrom yang dapat diubah.');
        }
    }
}
