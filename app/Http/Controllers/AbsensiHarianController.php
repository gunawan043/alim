<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Exports\AbsensiRecapExport;
use App\Exports\AbsensiSemesterFullExport;
use App\Http\Controllers\Concerns\AuthorizesAcademicScope;
use App\Models\AcademicYear;
use App\Models\AdminPresensiHarian;
use App\Models\LegerPresensi;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\StudyGroup;
use App\Services\AcademicPeriodService;
use App\Services\Evaluasi\ReviewWorkflowService;
use App\Services\SchoolUnitService;
use App\Support\UserJabatan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class AbsensiHarianController extends Controller
{
    use AuthorizesAcademicScope;

    // ── Helpers ───────────────────────────────────────────────────

    protected function getSchoolId(Request $request): ?string
    {
        return $request->attributes->get('schoolContextId');
    }

    protected function getActiveAcademicYear(): ?AcademicYear
    {
        return AcademicYear::where('is_active', true)->first();
    }

    /**
     * Cek apakah user adalah wali kelas dari rombel tertentu.
     */
    protected function isWaliKelasOf(Request $request, string $studyGroupId): bool
    {
        $user = Auth::user();
        $studyGroup = StudyGroup::find($studyGroupId);

        return $studyGroup && $studyGroup->homeroom_teacher_id === $user->id;
    }

    /**
     * Cek apakah user adalah Admin TU atau Waka.
     */
    /**
     * Boleh memilih rombel mana pun: TU, Waka, Kurikulum, KSP, dan setingkat (Super Admin).
     * Wali kelas hanya kelasnya sendiri.
     */
    protected function canFilterRombel(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        if ((method_exists($user, 'isSystemAdmin') && $user->isSystemAdmin())
            || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())) {
            return true;
        }

        if ($this->isAdminOrWaka()) {
            return true;
        }

        if (UserJabatan::hasAny($user, [
            'kepala satuan pendidikan',
            'wakil kepala satuan pendidikan',
            'kepala tata usaha',
            'tata usaha',
            'staf tata usaha',
            'koordinator kurikulum',
            'koordinator kesiswaan',
            'kepala tu sekolah',
            'tu sekolah',
            'staf tu sekolah',
            'tata usaha sekolah',
        ])) {
            return true;
        }

        $tugas = method_exists($user, 'tugasTambahan') ? $user->tugasTambahan->pluck('nama')->all() : [];

        return in_array('Tim Kurikulum', $tugas, true)
            || in_array('Tim Kesiswaan', $tugas, true);
    }

    /**
     * Absensi Kelas hanya untuk wali kelas, KSP, Waka, Kurikulum, Kesiswaan, dan TU.
     * Guru tanpa kewenangan ditolak (403) — konsisten dengan menu di sidebar.
     */
    protected function assertAbsensiAccess(Request $request): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403, 'Silakan masuk terlebih dahulu.');
        }

        if ($this->canFilterRombel()) {
            return;
        }

        $isWali = StudyGroup::withoutGlobalScope('school_context')
            ->where('homeroom_teacher_id', $user->id)
            ->where('is_active', true)
            ->when($this->getSchoolId($request), fn ($q, $sid) => $q->where('school_id', $sid))
            ->exists();

        if (! $isWali && $this->teachingStudyGroupIds() === []) {
            abort(403, 'Absensi Kelas hanya untuk wali kelas, guru mapel yang mengampu kelas, KSP, Waka, Kurikulum, Kesiswaan, dan TU.');
        }
    }

    /**
     * Rombel yang boleh dibuka guru non-wali: hanya rombel yang diampu pada
     * SK mengajar aktif. Wali kelas tetap memakai rumusnya sendiri.
     *
     * @return array<int, string>
     */
    protected function teachingStudyGroupIds(): array
    {
        $user = Auth::user();

        if (! $user) {
            return [];
        }

        return \App\Models\TeachingAssignment::query()
            ->where('teacher_id', $user->id)
            ->where('status', 'active')
            ->whereNotNull('study_group_id')
            ->when($this->getSchoolId(request()), fn ($q, $sid) => $q->where('school_id', $sid))
            ->when($this->getActiveAcademicYear(), fn ($q, $ay) => $q->where('academic_year_id', $ay->id))
            ->pluck('study_group_id')
            ->unique()
            ->values()
            ->all();
    }

    protected function isAdminOrWaka(): bool
    {
        $user = Auth::user();

        return $user && (canPermission('absensi-admin-tu') || canPermission('absensi-tata-usaha') || canPermission('absensi-wadir-1') || canPermission('absensi-wadir-2') || canPermission('absensi-wakil-kepala-sekolah') || canPermission('absensi-kepala-sekolah') || canPermission('absensi-kepala-sekolah-pondok'));
    }

    // ── INDEX — Dashboard Absensi Harian ────────────────────────

    public function index(Request $request, string $userId)
    {
        $this->assertAbsensiAccess($request);

        $user = Auth::user();
        $schoolId = $this->getSchoolId($request);
        $activeYear = $this->getActiveAcademicYear();

        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->date)
            : Carbon::today();

        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear?->semester ?? 'ganjil';

        // Admin TU / Waka: semua rombel semua sekolah. Wali Kelas: rombelnya sendiri.
        $isPrivileged = $user && (
            canPermission('absensi-admin-tu') ||
            canPermission('absensi-tata-usaha') ||
            canPermission('absensi-wakil-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah-pondok')
        );

        $canFilterRombel = $this->canFilterRombel();
        $teachingGroupIds = $this->teachingStudyGroupIds();

        $studyGroups = StudyGroup::withoutGlobalScope('school_context')
            ->with(['gradeLevel', 'homeroomTeacher'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->when(! $canFilterRombel, fn ($q) => $q->where(fn ($w) => $w
                ->where('homeroom_teacher_id', $user->id)
                ->orWhereIn('id', $teachingGroupIds)))
            ->orderBy('name')
            ->get();

        // Stats per rombel untuk tanggal terpilih
        $rombelStats = [];
        foreach ($studyGroups as $sg) {
            $totalSiswa = StudentClassHistory::withoutGlobalScope('school_context')
                ->where('study_group_id', $sg->id)
                ->where('academic_year_id', $activeYear?->id)
                ->where('is_active', true)
                ->count();

            if ($totalSiswa === 0) {
                $rombelStats[$sg->id] = null;

                continue;
            }

            $stats = AdminPresensiHarian::where('study_group_id', $sg->id)
                ->where('academic_year_id', $activeYear?->id)
                ->where('semester', $selectedSemester)
                ->whereDate('attendance_date', $selectedDate)
                ->selectRaw("
                    SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) as hadir,
                    SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as terlambat,
                    SUM(CASE WHEN status = 'izin' THEN 1 ELSE 0 END) as izin,
                    SUM(CASE WHEN status = 'sakit' THEN 1 ELSE 0 END) as sakit,
                    SUM(CASE WHEN status = 'alpa' THEN 1 ELSE 0 END) as alpa,
                    COUNT(DISTINCT student_id) as recorded
                ")
                ->first();

            $rombelStats[$sg->id] = [
                'total' => $totalSiswa,
                'hadir' => $stats->hadir ?? 0,
                'terlambat' => $stats->terlambat ?? 0,
                'izin' => $stats->izin ?? 0,
                'sakit' => $stats->sakit ?? 0,
                'alpa' => $stats->alpa ?? 0,
                'recorded' => $stats->recorded ?? 0,
            ];
        }

        $academicYears = AcademicYear::orderByDesc('name')->get();

        return view('absensi-harian.index', compact(
            'userId', 'studyGroups', 'rombelStats',
            'selectedDate', 'selectedSemester',
            'activeYear', 'academicYears',
        ));
    }

    // ── CREATE — Form Input Absensi ─────────────────────────────

    public function create(Request $request, string $userId)
    {
        $schoolId = $this->getSchoolId($request);
        $activeYear = $this->getActiveAcademicYear();

        if (! $activeYear) {
            return redirect()
                ->route('user.absensi.harian.index', ['userId' => $userId])
                ->with('error', 'Tidak ada tahun ajaran yang aktif.');
        }

        $user = Auth::user();
        $selectedDate = $request->filled('date')
            ? Carbon::parse($request->date)
            : Carbon::today();
        $selectedStudyGroupId = $request->filled('study_group_id') ? $request->study_group_id : null;

        if ($selectedStudyGroupId) {
            $selectedSg = StudyGroup::find($selectedStudyGroupId);
            if (! $selectedSg) {
                abort(404, 'Rombel tidak ditemukan.');
            }
            $this->authorizeStudyGroupScope($request, $selectedSg);
        }

        $this->assertAbsensiAccess($request);

        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear->semester;
        $inputMode = $request->input('mode', 'radio');

        // Admin TU / Waka: semua rombel semua sekolah. Wali Kelas: rombelnya sendiri.
        $isPrivileged = $user && (
            canPermission('absensi-admin-tu') ||
            canPermission('absensi-tata-usaha') ||
            canPermission('absensi-wakil-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah-pondok')
        );

        $canFilterRombel = $this->canFilterRombel();
        $teachingGroupIds = $this->teachingStudyGroupIds();

        // Query StudyGroup langsung — bypass global scope
        $studyGroupQuery = StudyGroup::withoutGlobalScope('school_context')
            ->with(['gradeLevel', 'homeroomTeacher'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->orderBy('name');

        if (! $canFilterRombel) {
            $studyGroupQuery->where(fn ($w) => $w
                ->where('homeroom_teacher_id', $user->id)
                ->orWhereIn('id', $teachingGroupIds));
        }

        $studyGroups = $studyGroupQuery->get();

        // Validasi rombel yang dipilih
        if ($selectedStudyGroupId && ! $studyGroups->contains('id', $selectedStudyGroupId)) {
            $selectedStudyGroupId = null;
        }

        // Wali kelas: langsung ke kelasnya (tanpa memilih rombel).
        if (! $canFilterRombel && ! $selectedStudyGroupId) {
            $selectedStudyGroupId = $studyGroups->first()?->id;
        }

        $students = collect();
        $existingRecords = collect();

        if ($selectedStudyGroupId && $activeYear) {
            $histories = StudentClassHistory::withoutGlobalScope('school_context')
                ->with('student')
                ->where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $activeYear->id)
                ->where('is_active', true)
                ->orderBy('attendance_number')
                ->get();

            $students = $histories->pluck('student');

            $existingRecords = AdminPresensiHarian::where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $activeYear->id)
                ->where('semester', $selectedSemester)
                ->whereDate('attendance_date', $selectedDate)
                ->get()
                ->keyBy('student_id');
        }

        $academicYears = AcademicYear::orderByDesc('name')->get();

        return view('absensi-harian.create', compact(
            'userId', 'studyGroups', 'students', 'existingRecords',
            'selectedDate', 'selectedStudyGroupId', 'selectedSemester',
            'activeYear', 'academicYears', 'inputMode',

            'canFilterRombel', ));
    }

    // ── STORE — Simpan Absensi ───────────────────────────────────

    public function store(Request $request, string $userId)
    {
        $schoolId = $this->getSchoolId($request);
        $activeYear = $this->getActiveAcademicYear();

        if (! $activeYear) {
            return redirect()
                ->route('user.absensi.harian.index', ['userId' => $userId])
                ->with('error', 'Tidak ada tahun ajaran aktif. Silakan aktifkan tahun ajaran terlebih dahulu.');
        }

        $validated = $request->validate([
            'study_group_id' => 'required|exists:study_groups,id',
            'attendance_date' => 'required|date',
            'semester' => 'required|in:ganjil,genap',
            'records' => 'required|array|min:1',
            'records.*.student_id' => 'required|exists:students,id',
            'records.*.status' => 'required|in:hadir,terlambat,izin,sakit,alpa',
            'records.*.notes' => 'nullable|string|max:255',
        ]);

        // Otorisasi: hanya Admin TU / Waka / Wali Kelas rombel tsb / guru pengampu
        if (! $this->canFilterRombel()
            && ! $this->isWaliKelasOf($request, $validated['study_group_id'])
            && ! in_array($validated['study_group_id'], $this->teachingStudyGroupIds(), true)) {
            abort(403, 'Anda bukan wali kelas atau guru pengampu rombel ini.');
        }

        // Validasi integritas: seluruh santri harus anggota aktif rombel ini.
        $validStudentIds = StudentClassHistory::where('study_group_id', $validated['study_group_id'])
            ->where('academic_year_id', $activeYear->id)
            ->where('is_active', true)
            ->pluck('student_id')
            ->all();

        $invalidStudents = collect($validated['records'])
            ->pluck('student_id')
            ->diff($validStudentIds);

        if ($invalidStudents->isNotEmpty()) {
            abort(422, 'Terdapat santri yang bukan anggota aktif rombel ini.');
        }

        $inputMode = $request->input('mode', 'radio');
        $date = Carbon::parse($validated['attendance_date']);
        $records = $validated['records'];

        TransaksiKunci::jalankan(function () use ($records, $validated, $date, $activeYear) {
            foreach ($records as $record) {
                // Tanggal tersimpan sebagai DATETIME ('Y-m-d 00:00:00') walau
                // kolomnya date. updateOrCreate dengan kunci 'Y-m-d' karena itu
                // tidak menemukan baris lama → INSERT → bentrok
                // presensi_harian_unique (study_group_id, academic_year_id,
                // semester, attendance_date, student_id) → 500 saat simpan ulang
                // tanggal yang sama. Pencarian memakai whereDate.
                $row = AdminPresensiHarian::query()
                    ->where('study_group_id', $validated['study_group_id'])
                    ->where('academic_year_id', $activeYear->id)
                    ->where('semester', $validated['semester'])
                    ->where('student_id', $record['student_id'])
                    ->whereDate('attendance_date', $date->toDateString())
                    ->first();

                if ($row) {
                    $row->update([
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                    ]);
                } else {
                    AdminPresensiHarian::create([
                        'study_group_id' => $validated['study_group_id'],
                        'academic_year_id' => $activeYear->id,
                        'semester' => $validated['semester'],
                        'attendance_date' => $date->toDateString(),
                        'student_id' => $record['student_id'],
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                    ]);
                }
            }
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['saved' => true, 'message' => 'Absensi tersimpan.']);
        }

        return redirect()
            ->route('user.absensi.harian.create', [
                'userId' => $userId,
                'study_group_id' => $validated['study_group_id'],
                'date' => $date->toDateString(),
                'semester' => $validated['semester'],
                'mode' => $inputMode,
            ])
            ->with('success', 'Absensi berhasil disimpan.');
    }

    // ── RECAP BULANAN — Tabel dengan Kolom Tanggal 1-31 ─────────

    public function recapDetail(Request $request, string $userId)
    {
        $schoolId = $this->getSchoolId($request);
        $user = Auth::user();
        $activeYear = $this->getActiveAcademicYear();

        $selectedStudyGroupId = $request->filled('study_group_id') ? $request->study_group_id : null;

        if ($selectedStudyGroupId) {
            $selectedSg = StudyGroup::find($selectedStudyGroupId);
            if (! $selectedSg) {
                abort(404, 'Rombel tidak ditemukan.');
            }
            $this->authorizeStudyGroupScope($request, $selectedSg);
        }
        $selectedMonth = $request->filled('month') ? (int) $request->month : (int) now()->month;
        $selectedYear = $request->filled('year') ? (int) $request->year : (int) now()->year;
        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear?->semester ?? 'ganjil';

        // ARSIP PERIODE: pilih tahun ajaran (default TA aktif).
        $academicYears = AcademicYear::orderByDesc('start_date')->orderByDesc('name')->get();
        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : $activeYear?->id;
        $selectedAy = $academicYears->firstWhere('id', $selectedAyId) ?? $activeYear;
        $isArchiveAy = $selectedAy && $activeYear
            && (string) $selectedAy->id !== (string) $activeYear->id;

        $isPrivileged = $user && (
            canPermission('absensi-admin-tu') ||
            canPermission('absensi-tata-usaha') ||
            canPermission('absensi-wakil-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah-pondok')
        );

        $canFilterRombel = $this->canFilterRombel();
        $teachingGroupIds = $this->teachingStudyGroupIds();

        $studyGroups = StudyGroup::withoutGlobalScope('school_context')
            ->with(['gradeLevel', 'homeroomTeacher'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->when(! $canFilterRombel, fn ($q) => $q->where(fn ($w) => $w
                ->where('homeroom_teacher_id', $user->id)
                ->orWhereIn('id', $teachingGroupIds)))
            ->orderBy('name')
            ->get();

        // Wali kelas langsung memakai kelasnya, tanpa harus memilih filter.
        if (! $selectedStudyGroupId && ! $canFilterRombel && $studyGroups->isNotEmpty()) {
            $selectedStudyGroupId = $studyGroups->first()->id;
        }

        $startDate = Carbon::create($selectedYear, $selectedMonth, 1)->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();
        $daysInMonth = $startDate->daysInMonth;

        $studentRows = collect();
        $dateMap = []; // [student_id][date_string] => status

        if ($selectedStudyGroupId && $selectedAy) {
            // ARSIP: tampilkan seluruh anggota rombel pada TA tersebut (termasuk yang
            // sudah pindah) agar rekap kehadiran TA lama tetap lengkap.
            $histories = StudentClassHistory::withoutGlobalScope('school_context')
                ->with('student')
                ->where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAy->id)
                ->orderBy('attendance_number')
                ->get();

            // Ambil semua record absensi bulan tersebut dalam 1 query
            $allRecords = AdminPresensiHarian::where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAy->id)
                ->where('semester', $selectedSemester)
                ->whereBetween('attendance_date', [$startDate, $endDate])
                ->get();

            foreach ($allRecords as $rec) {
                $dateMap[$rec->student_id][$rec->attendance_date->toDateString()] = $rec;
            }

            foreach ($histories as $history) {
                $studentRows->push($history->student);
            }
        }

        $months = collect(range(1, 12))->map(fn ($m) => [
            'value' => $m,
            'label' => Carbon::create(2024, $m, 1)->locale('id')->monthName,
        ]);

        // ── Export Excel
        if ($request->filled('export')) {
            $studyGroup = $studyGroups->firstWhere('id', $selectedStudyGroupId);
            $rombelName = $studyGroup ? $studyGroup->full_name : 'Semua Rombel';
            $homeroomName = $studyGroup?->homeroomTeacher?->name ?? '';
            $schoolName = $studyGroup?->school?->name ?? '';

            $months = $selectedSemester === 'ganjil'
                ? [7, 8, 9, 10, 11, 12]
                : [1, 2, 3, 4, 5, 6];
            $year = $selectedYear;

            $groupedData = [];
            foreach ($months as $month) {
                $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $monthRecords = AdminPresensiHarian::where('study_group_id', $selectedStudyGroupId)
                    ->where('academic_year_id', $selectedAy->id)
                    ->where('semester', $selectedSemester)
                    ->whereBetween('attendance_date', [$monthStart, $monthEnd])
                    ->get();
                foreach ($monthRecords as $rec) {
                    $groupedData[$month][$rec->student_id][$rec->attendance_date->toDateString()] = $rec;
                }
            }

            return Excel::download(
                new AbsensiSemesterFullExport(
                    $studentRows,
                    collect($groupedData),
                    $rombelName,
                    $homeroomName,
                    $schoolName,
                    $selectedSemester,
                    $selectedAy?->name ?? '',
                    $year,
                ),
                "rekap-absensi-semester-{$rombelName}-".ucfirst($selectedSemester).'.xlsx'
            );
        }

        return view('absensi-harian.recap-detail', compact(
            'userId', 'studyGroups', 'studentRows', 'dateMap',
            'selectedStudyGroupId', 'selectedMonth', 'selectedYear', 'selectedSemester',
            'months', 'academicYears', 'selectedAyId', 'isArchiveAy', 'startDate', 'endDate', 'daysInMonth',
        ));
    }

    /**
     * Build data untuk export detail (kolom tanggal).
     */
    protected function buildRecapDetailData($studentRows, $dateMap, Carbon $startDate, int $daysInMonth): Collection
    {
        $rows = collect();
        foreach ($studentRows as $student) {
            $row = collect([
                $student->nis ?? '-',
                $student->name,
                $student->gender,
            ]);

            $totalS = 0;
            $totalI = 0;
            $totalA = 0;

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dateStr = $startDate->copy()->day($d)->toDateString();
                $record = $dateMap[$student->id][$dateStr] ?? null;
                $symbol = match ($record?->status) {
                    'hadir' => 'H',
                    'terlambat' => 'T',
                    'izin' => 'I',
                    'sakit' => 'S',
                    'alpa' => 'A',
                    default => '·',
                };
                if ($record?->status === 'sakit') {
                    $totalS++;
                } elseif ($record?->status === 'izin') {
                    $totalI++;
                } elseif ($record?->status === 'alpa') {
                    $totalA++;
                }
                $row->push($symbol);
            }

            $row->push($totalS);
            $row->push($totalI);
            $row->push($totalA);

            $rows->push($row);
        }

        return $rows;
    }

    // ── RECAP BULANAN LAMA (summary Excel) — masih dipertahankan ──

    public function recap(Request $request, string $userId)
    {
        $schoolId = $this->getSchoolId($request);
        $user = Auth::user();
        $activeYear = $this->getActiveAcademicYear();

        $selectedStudyGroupId = $request->filled('study_group_id') ? $request->study_group_id : null;

        if ($selectedStudyGroupId) {
            $selectedSg = StudyGroup::find($selectedStudyGroupId);
            if (! $selectedSg) {
                abort(404, 'Rombel tidak ditemukan.');
            }
            $this->authorizeStudyGroupScope($request, $selectedSg);
        }

        $this->assertAbsensiAccess($request);

        $selectedMonth = $request->filled('month') ? (int) $request->month : (int) now()->month;
        $selectedYear = $request->filled('year') ? (int) $request->year : (int) now()->year;
        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear?->semester ?? 'ganjil';

        // ARSIP PERIODE: rekap dapat melihat TA lama (seluruh anggota periode tsb).
        $academicYears = AcademicYear::orderByDesc('start_date')->orderByDesc('name')->get();
        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : $activeYear?->id;
        $selectedAy = $academicYears->firstWhere('id', $selectedAyId) ?? $activeYear;
        $isArchiveAy = $selectedAy && $activeYear
            && (string) $selectedAy->id !== (string) $activeYear->id;

        $isPrivileged = $user && (
            canPermission('absensi-admin-tu') ||
            canPermission('absensi-tata-usaha') ||
            canPermission('absensi-wadir-1') ||
            canPermission('absensi-wadir-2') ||
            canPermission('absensi-wakil-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah-pondok')
        );

        $canFilterRombel = $this->canFilterRombel();
        $teachingGroupIds = $this->teachingStudyGroupIds();

        $studyGroups = StudyGroup::withoutGlobalScope('school_context')
            ->with(['gradeLevel', 'homeroomTeacher'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->when(! $canFilterRombel, fn ($q) => $q->where(fn ($w) => $w
                ->where('homeroom_teacher_id', $user->id)
                ->orWhereIn('id', $teachingGroupIds)))
            ->orderBy('name')
            ->get();

        // Wali kelas langsung memakai kelasnya, tanpa harus memilih filter.
        if (! $selectedStudyGroupId && ! $canFilterRombel && $studyGroups->isNotEmpty()) {
            $selectedStudyGroupId = $studyGroups->first()->id;
        }

        // ── Build data rekap
        $rekapData = collect();
        if ($selectedStudyGroupId && $selectedAy) {
            $startDate = Carbon::create($selectedYear, $selectedMonth, 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();

            // ARSIP: tampilkan seluruh anggota rombel pada TA tersebut (termasuk yang
            // sudah pindah) agar rekap kehadiran TA lama tetap lengkap.
            $histories = StudentClassHistory::withoutGlobalScope('school_context')
                ->with('student')
                ->where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAy->id)
                ->orderBy('attendance_number')
                ->get();

            foreach ($histories as $history) {
                $student = $history->student;
                $records = AdminPresensiHarian::where('student_id', $student->id)
                    ->where('academic_year_id', $selectedAy->id)
                    ->where('semester', $selectedSemester)
                    ->whereBetween('attendance_date', [$startDate, $endDate])
                    ->get();

                $rekapData->push([
                    'student_id' => $student->id,
                    'nis' => $student->nis,
                    'name' => $student->name,
                    'gender' => $student->gender,
                    'hadir' => $records->where('status', 'hadir')->count(),
                    'terlambat' => $records->where('status', 'terlambat')->count(),
                    'izin' => $records->where('status', 'izin')->count(),
                    'sakit' => $records->where('status', 'sakit')->count(),
                    'alpa' => $records->where('status', 'alpa')->count(),
                ]);
            }
        }

        // ── Tren kehadiran: mingguan pada bulan terpilih, bulanan pada semester.
        $attendanceTrend = ['weekly' => [], 'monthly' => []];
        if ($selectedStudyGroupId && $selectedAy) {
            $trendRecords = AdminPresensiHarian::where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAy->id)
                ->where('semester', $selectedSemester)
                ->get();

            $summarize = function ($rows): array {
                $counts = [
                    'hadir' => $rows->where('status', 'hadir')->count(),
                    'terlambat' => $rows->where('status', 'terlambat')->count(),
                    'izin' => $rows->where('status', 'izin')->count(),
                    'sakit' => $rows->where('status', 'sakit')->count(),
                    'alpa' => $rows->where('status', 'alpa')->count(),
                ];
                $total = array_sum($counts);
                $counts['total'] = $total;
                $counts['percent'] = $total > 0
                    ? round((($counts['hadir'] + $counts['terlambat']) / $total) * 100, 1)
                    : 0;

                return $counts;
            };

            $monthStart = Carbon::create($selectedYear, $selectedMonth, 1)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $cursor = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
            $weekNo = 1;

            while ($cursor->lte($monthEnd)) {
                $rangeStart = $cursor->copy()->lt($monthStart) ? $monthStart->copy() : $cursor->copy();
                $rangeEnd = $cursor->copy()->endOfWeek(Carbon::SUNDAY);
                if ($rangeEnd->gt($monthEnd)) {
                    $rangeEnd = $monthEnd->copy();
                }

                $attendanceTrend['weekly'][] = array_merge([
                    'label' => 'Pekan '.$weekNo,
                    'range' => $rangeStart->format('j').'–'.$rangeEnd->format('j M'),
                ], $summarize($trendRecords->filter(
                    fn ($row) => $row->attendance_date->between($rangeStart, $rangeEnd)
                )));

                $cursor->addWeek();
                $weekNo++;
            }

            $startYear = $selectedAy->start_date
                ? Carbon::parse($selectedAy->start_date)->year
                : (int) substr((string) $selectedAy->name, 0, 4);
            $semesterMonths = $selectedSemester === 'genap' ? range(1, 6) : range(7, 12);

            foreach ($semesterMonths as $month) {
                $year = $selectedSemester === 'genap' ? $startYear + 1 : $startYear;
                $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();

                $attendanceTrend['monthly'][] = array_merge([
                    'label' => ucfirst($monthStart->locale('id')->monthName),
                    'range' => $monthStart->format('M Y'),
                ], $summarize($trendRecords->filter(
                    fn ($row) => $row->attendance_date->year === $year
                        && $row->attendance_date->month === $month
                )));
            }
        }

        // ── Export Excel jika diminta
        if ($request->filled('export')) {
            $studyGroup = $studyGroups->firstWhere('id', $selectedStudyGroupId);
            $monthName = Carbon::create($selectedYear, $selectedMonth, 1)->locale('id')->monthName;
            $rombelName = $studyGroup ? $studyGroup->full_name : 'Semua Rombel';
            $monthYear = "{$monthName} {$selectedYear}";

            return Excel::download(
                new AbsensiRecapExport($rekapData, $rombelName, $monthYear, ucfirst($selectedSemester)),
                "rekap-absensi-{$rombelName}-{$monthYear}.xlsx"
            );
        }

        $months = collect(range(1, 12))->map(fn ($m) => [
            'value' => $m,
            'label' => Carbon::create(2024, $m, 1)->locale('id')->monthName,
        ]);

        return view('absensi-harian.recap', compact(
            'userId', 'studyGroups', 'rekapData', 'attendanceTrend',
            'selectedStudyGroupId', 'selectedMonth', 'selectedYear',
            'selectedSemester', 'months', 'academicYears', 'selectedAyId', 'isArchiveAy',
        ));
    }

    // ── RECAP SEMESTER — Rekap Semester (Excel) ───────────────────

    public function recapSemester(Request $request, string $userId)
    {
        $schoolId = $this->getSchoolId($request);
        $user = Auth::user();
        $activeYear = $this->getActiveAcademicYear();

        $selectedStudyGroupId = $request->filled('study_group_id') ? $request->study_group_id : null;

        if ($selectedStudyGroupId) {
            $selectedSg = StudyGroup::find($selectedStudyGroupId);
            if (! $selectedSg) {
                abort(404, 'Rombel tidak ditemukan.');
            }
            $this->authorizeStudyGroupScope($request, $selectedSg);
        }

        $this->assertAbsensiAccess($request);

        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : $activeYear?->id;
        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear?->semester ?? 'ganjil';

        $isPrivileged = $user && (
            canPermission('absensi-admin-tu') ||
            canPermission('absensi-tata-usaha') ||
            canPermission('absensi-wadir-1') ||
            canPermission('absensi-wadir-2') ||
            canPermission('absensi-wakil-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah') ||
            canPermission('absensi-kepala-sekolah-pondok')
        );

        $canFilterRombel = $this->canFilterRombel();
        $teachingGroupIds = $this->teachingStudyGroupIds();

        $studyGroups = StudyGroup::withoutGlobalScope('school_context')
            ->with(['gradeLevel', 'homeroomTeacher'])
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->when(! $canFilterRombel, fn ($q) => $q->where(fn ($w) => $w
                ->where('homeroom_teacher_id', $user->id)
                ->orWhereIn('id', $teachingGroupIds)))
            ->orderBy('name')
            ->get();

        $academicYears = AcademicYear::orderByDesc('name')->get();

        // Wali kelas langsung memakai kelasnya, tanpa harus memilih filter.
        if (! $selectedStudyGroupId && ! $canFilterRombel && $studyGroups->isNotEmpty()) {
            $selectedStudyGroupId = $studyGroups->first()->id;
        }

        $rekapData = collect();
        $studentRows = collect();
        $groupedData = [];
        if ($selectedStudyGroupId && $selectedAyId) {
            $selectedAy = $academicYears->firstWhere('id', $selectedAyId);

            // ARSIP: tampilkan seluruh anggota rombel pada TA tersebut (termasuk yang
            // sudah pindah) agar rekap kehadiran TA lama tetap lengkap.
            $histories = StudentClassHistory::withoutGlobalScope('school_context')
                ->with('student')
                ->where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAyId)
                ->orderBy('attendance_number')
                ->get();

            $months = $selectedSemester === 'ganjil'
                ? [7, 8, 9, 10, 11, 12]
                : [1, 2, 3, 4, 5, 6];
            $year = (int) substr($selectedAy?->name ?? '', 0, 4);
            $studentIds = $histories->pluck('student.id')->toArray();

            // Bulk fetch semua record absensi semester untuk semua siswa
            $allRecords = AdminPresensiHarian::whereIn('student_id', $studentIds)
                ->where('academic_year_id', $selectedAyId)
                ->where('semester', $selectedSemester)
                ->get();

            // Rekap yang pernah diisi manual dari halaman ini (atau dari tab
            // Presensi leger). Angka manual menang atas hitungan absensi harian
            // dan menjadi angka yang dibaca leger.
            $manualMap = LegerPresensi::query()
                ->where('study_group_id', $selectedStudyGroupId)
                ->where('academic_year_id', $selectedAyId)
                ->where('semester', $selectedSemester)
                ->whereIn('student_id', $studentIds)
                ->get()
                ->keyBy('student_id');

            foreach ($histories as $history) {
                $student = $history->student;
                $studentRows->push($student);
                $sid = $student->id;

                foreach ($months as $month) {
                    $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
                    $monthEnd = $monthStart->copy()->endOfMonth();
                    $groupedData[$month][$sid] = $allRecords
                        ->filter(fn ($r) => $r->student_id === $sid && $r->attendance_date->between($monthStart, $monthEnd))
                        ->keyBy(fn ($r) => $r->attendance_date->toDateString());
                }

                $harian = [
                    'hadir' => $allRecords->where('student_id', $sid)->where('status', 'hadir')->count(),
                    'terlambat' => $allRecords->where('student_id', $sid)->where('status', 'terlambat')->count(),
                    'izin' => $allRecords->where('student_id', $sid)->where('status', 'izin')->count(),
                    'sakit' => $allRecords->where('student_id', $sid)->where('status', 'sakit')->count(),
                    'alpa' => $allRecords->where('student_id', $sid)->where('status', 'alpa')->count(),
                ];

                $manual = $manualMap->get($sid);

                // Baris manual belum tentu memuat rincian lima status (data
                // lama hanya S/I/A). Bila rinciannya tidak ada, angka harian
                // tetap dipakai supaya kolom tidak berubah jadi nol.
                $rekap = $harian;
                if ($manual) {
                    foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa'] as $key) {
                        if ($manual->{$key} !== null) {
                            $rekap[$key] = (int) $manual->{$key};
                        }
                    }
                }

                $rekapData->push([
                    'student_id' => $sid,
                    'nis' => $student->nis,
                    'name' => $student->name,
                    'gender' => $student->gender,
                    'hadir' => $rekap['hadir'],
                    'terlambat' => $rekap['terlambat'],
                    'izin' => $rekap['izin'],
                    'sakit' => $rekap['sakit'],
                    'alpa' => $rekap['alpa'],
                    'manual' => $manual !== null,
                    'harian' => $harian,
                ]);
            }
        }

        // ── Export Excel
        if ($request->filled('export')) {
            $studyGroup = $studyGroups->firstWhere('id', $selectedStudyGroupId);
            $selectedAy = $academicYears->firstWhere('id', $selectedAyId);
            $rombelName = $studyGroup ? $studyGroup->full_name : 'Semua Rombel';
            $schoolName = $studyGroup?->school?->name ?? '';
            $homeroomName = $studyGroup?->homeroomTeacher?->name ?? '';
            $academicYearName = $selectedAy?->name ?? '';

            return Excel::download(
                new AbsensiSemesterFullExport(
                    $studentRows,
                    collect($groupedData),
                    $rombelName,
                    $homeroomName,
                    $schoolName,
                    $selectedSemester,
                    $academicYearName,
                    $year,
                ),
                "rekap-absensi-semester-{$rombelName}-".ucfirst($selectedSemester).'.xlsx'
            );
        }

        return view('absensi-harian.recap-semester', compact(
            'userId', 'studyGroups', 'rekapData',
            'selectedStudyGroupId', 'selectedAyId', 'selectedSemester',
            'academicYears',
        ) + [
            'canEditRekap' => $this->canEditRekapManual($request, $selectedStudyGroupId),
        ]);
    }

    /**
     * Boleh mengisi rekap presensi langsung dari tabel rekap semester?
     *
     * Sama dengan pihak yang boleh membuka filter rombel (TU, Waka, Kurikulum,
     * Kesiswaan) ditambah wali kelas rombel tersebut. Guru mapel yang bukan
     * wali hanya melihat angka.
     */
    protected function canEditRekapManual(Request $request, ?string $studyGroupId): bool
    {
        if ($this->canFilterRombel()) {
            return true;
        }

        if (! $studyGroupId) {
            return false;
        }

        return StudyGroup::withoutGlobalScope('school_context')
            ->whereKey($studyGroupId)
            ->where('homeroom_teacher_id', Auth::id())
            ->exists();
    }

    /**
     * Simpan rekap presensi per santri dari halaman Rekap Absensi Semester.
     *
     * Rincian lima status disimpan di admin_leger_presensi, sekaligus S/I/A
     * yang dibaca leger dan rapor (S = hadir + terlambat, I = izin + sakit,
     * A = alpa). Halaman leger tidak perlu diubah: rekap presensi di sana
     * membaca tabel yang sama.
     */
    public function recapSemesterStore(Request $request, string $userId)
    {
        $this->assertAbsensiAccess($request);

        $validated = $request->validate([
            'study_group_id' => 'required|string|exists:study_groups,id',
            'academic_year_id' => 'required|string|exists:academic_years,id',
            'semester' => 'required|in:ganjil,genap',
            'rekap' => 'required|array|min:1',
            'rekap.*.hadir' => 'nullable|integer|min:0|max:999',
            'rekap.*.terlambat' => 'nullable|integer|min:0|max:999',
            'rekap.*.izin' => 'nullable|integer|min:0|max:999',
            'rekap.*.sakit' => 'nullable|integer|min:0|max:999',
            'rekap.*.alpa' => 'nullable|integer|min:0|max:999',
        ]);

        $studyGroup = StudyGroup::withoutGlobalScope('school_context')
            ->findOrFail($validated['study_group_id']);

        $this->authorizeStudyGroupScope($request, $studyGroup);

        $this->assertNotArchivedRecap($validated['academic_year_id']);

        abort_unless(
            $this->canEditRekapManual($request, $studyGroup->id),
            403,
            'Rekap presensi hanya dapat diisi oleh TU, Waka, Kurikulum, Kesiswaan, atau wali kelas.'
        );

        $studentIds = collect($validated['rekap'])->keys();

        $validStudentIds = StudentClassHistory::withoutGlobalScope('school_context')
            ->where('study_group_id', $studyGroup->id)
            ->where('academic_year_id', $validated['academic_year_id'])
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->all();

        abort_if(
            $studentIds->diff($validStudentIds)->isNotEmpty(),
            422,
            'Terdapat santri yang bukan anggota rombel ini pada tahun ajaran tersebut.'
        );

        $statusKeys = ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];
        $saved = 0;

        TransaksiKunci::jalankan(function () use ($validated, $studyGroup, $statusKeys, &$saved) {
            foreach ($validated['rekap'] as $studentId => $values) {
                $payload = [];
                foreach ($statusKeys as $key) {
                    $payload[$key] = isset($values[$key]) ? (int) $values[$key] : null;
                }

                // Semua kolom dikosongkan → hapus override supaya leger dan
                // rekap kembali mengikuti absensi harian.
                if (collect($payload)->filter(fn ($v) => $v !== null)->isEmpty()) {
                    LegerPresensi::where('study_group_id', $studyGroup->id)
                        ->where('academic_year_id', $validated['academic_year_id'])
                        ->where('semester', $validated['semester'])
                        ->where('student_id', $studentId)
                        ->delete();

                    continue;
                }

                // Kolom yang tidak dikirim tetap null agar tidak menimpa angka
                // yang mungkin sudah diisi dari tab Presensi leger.
                $sum = fn (array $keys) => collect($keys)
                    ->map(fn ($k) => $payload[$k])
                    ->filter(fn ($v) => $v !== null)
                    ->sum();

                $s = ($payload['hadir'] === null && $payload['terlambat'] === null)
                    ? null
                    : $sum(['hadir', 'terlambat']);
                $i = ($payload['izin'] === null && $payload['sakit'] === null)
                    ? null
                    : $sum(['izin', 'sakit']);
                $a = $payload['alpa'];

                LegerPresensi::updateOrCreate(
                    [
                        'study_group_id' => $studyGroup->id,
                        'academic_year_id' => $validated['academic_year_id'],
                        'semester' => $validated['semester'],
                        'student_id' => $studentId,
                    ],
                    $payload + ['s' => $s, 'i' => $i, 'a' => $a]
                );

                $saved++;
            }
        });

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'saved' => true,
                'count' => $saved,
                'message' => 'Rekap presensi tersimpan dan langsung dipakai leger.',
            ]);
        }

        return redirect()
            ->route('user.absensi.harian.recap.semester', [
                'userId' => $userId,
                'study_group_id' => $studyGroup->id,
                'academic_year_id' => $validated['academic_year_id'],
                'semester' => $validated['semester'],
            ])
            ->with('success', 'Rekap presensi tersimpan dan langsung dipakai leger.');
    }

    /**
     * ARSIP PERIODE: rekap pada TA arsip atau periode terkunci tidak dapat
     * diubah; datanya tetap dapat dibaca dan diekspor.
     */
    protected function assertNotArchivedRecap(?string $academicYearId): void
    {
        app(AcademicPeriodService::class)->assertWritable($academicYearId, 'Rekap presensi');
    }

    // ── SHOW — Detail Per Siswa ──────────────────────────────────

    public function show(Request $request, string $userId, string $studentUuid)
    {
        $schoolId = $this->getSchoolId($request);
        $activeYear = $this->getActiveAcademicYear();

        $studentQuery = Student::query();
        if ($schoolId) {
            app(SchoolUnitService::class)->scopeStudents($studentQuery, $schoolId);
        }
        $student = $studentQuery->findOrFail($studentUuid);

        $selectedAyId = $request->filled('academic_year_id')
            ? $request->academic_year_id
            : $activeYear?->id;
        $selectedSemester = $request->filled('semester')
            ? $request->semester
            : $activeYear?->semester ?? 'ganjil';
        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->start_date)
            : $activeYear?->start_date ?? Carbon::today()->startOfMonth();
        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->end_date)
            : Carbon::today();

        $records = AdminPresensiHarian::with('studyGroup')
            ->where('student_id', $studentUuid)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSemester)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->orderBy('attendance_date')
            ->paginate(31)
            ->withQueryString();

        // Summary stats
        $stats = AdminPresensiHarian::where('student_id', $studentUuid)
            ->where('academic_year_id', $selectedAyId)
            ->where('semester', $selectedSemester)
            ->selectRaw("
                SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) as hadir,
                SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as terlambat,
                SUM(CASE WHEN status = 'izin' THEN 1 ELSE 0 END) as izin,
                SUM(CASE WHEN status = 'sakit' THEN 1 ELSE 0 END) as sakit,
                SUM(CASE WHEN status = 'alpa' THEN 1 ELSE 0 END) as alpa,
                COUNT(*) as total
            ")
            ->first();

        $academicYears = AcademicYear::orderByDesc('name')->get();

        return view('absensi-harian.show', compact(
            'userId', 'student', 'records', 'stats',
            'selectedAyId', 'selectedSemester', 'startDate', 'endDate',
            'academicYears',
        ));
    }

    public function exportStudent(Request $request, string $userId, string $studentUuid)
    {
        // $studentUuid is actually the student's UUID primary key (not a separate 'uuid' column)
        $student = Student::with('currentClassHistory.studyGroup')->findOrFail($studentUuid);

        $this->ensureSchoolScope($request, $student->school_id, 'Santri tidak ditemukan pada satuan pendidikan Anda.');

        $user = $request->user();

        if (! $this->isCrossClassOfficer($user)) {
            $studyGroup = $student->currentClassHistory?->studyGroup;
            if (! $studyGroup || (string) $studyGroup->homeroom_teacher_id !== (string) $user->id) {
                abort(403, 'Anda hanya dapat mengekspor data kelas yang Anda walikan.');
            }
        }

        $records = AdminPresensiHarian::where('student_id', $student->id)
            ->orderBy('attendance_date', 'desc')
            ->get();

        $header = 'LAPORAN ABSENSI HARIAN';
        $filename = "absensi_{$student->nisn}_{$student->name}.xls";

        header('Content-Type: application/vnd.ms-excel');
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header('Pragma: no-cache');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

        ob_start();
        echo '<html><head><meta http-equiv="Content-Type" content="text/html;charset=UTF-8"></head><body>';
        echo "<h2>$header</h2>";
        echo "<p>Nama: {$student->name} | NISN: {$student->nisn}</p>";
        if ($student->currentClassHistory) {
            echo '<p>Rombel: '.$student->currentClassHistory->studyGroup->full_name.'</p>';
        }
        echo "<table border='1'>";
        echo '<tr><th>Tanggal</th><th>Status</th><th>Catatan</th></tr>';
        foreach ($records as $r) {
            echo '<tr>';
            echo '<td>'.$r->attendance_date->format('d/m/Y').'</td>';
            echo '<td>'.$r->status.'</td>';
            echo '<td>'.($r->notes ?? '-').'</td>';
            echo '</tr>';
        }
        echo '</table></body></html>';
        exit;
    }

    /**
     * Verifikasi kesesuaian baris presensi harian (hasil sinkronisasi/manual).
     * Hanya wali kelas rombel atau petugas berwenang (TU/Waka).
     */
    public function verify(Request $request, string $userId, string $recordId)
    {
        $record = AdminPresensiHarian::findOrFail($recordId);

        if (! $this->isAdminOrWaka()
            && ! $this->isWaliKelasOf($request, $record->study_group_id)
            && ! in_array($record->study_group_id, $this->teachingStudyGroupIds(), true)) {
            abort(403, 'Hanya wali kelas rombel, guru pengampu, atau petugas berwenang yang dapat memverifikasi.');
        }

        $schoolId = $this->getSchoolId($request);
        $record->loadMissing('studyGroup');

        if ($schoolId && $record->studyGroup && (string) $record->studyGroup->school_id !== (string) $schoolId) {
            abort(404, 'Data tidak ditemukan pada satuan pendidikan Anda.');
        }

        $record->forceFill([
            'verified_at' => now(),
            'verified_by' => $request->user()?->id,
        ])->save();

        app(ReviewWorkflowService::class)->audit($record, 'attendance_verified', $request->user());

        return back()->with('success', 'Kesesuaian presensi ditandai terverifikasi.');
    }
}
