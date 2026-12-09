<?php

namespace App\Http\Controllers\Tahfidz;

use App\Support\TransaksiKunci;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzStudentTarget;
use App\Services\TahfidzAccess;
use App\Services\TahfidzProgressService;
use App\Services\TahfidzTargetService;
use Illuminate\Http\Request;

class TahfidzTargetController extends Controller
{
    public function __construct(
        private readonly TahfidzAccess $access,
        private readonly TahfidzProgressService $progress,
        private readonly TahfidzTargetService $targets,
    ) {}

    public function index(Request $request, string $userId)
    {
        $this->authorizeView($request);

        $academicYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::orderByDesc('start_date')->first();
        $groups = $this->accessibleGroups($request, $academicYear?->id);
        $groupIds = $groups->pluck('id');
        $inputGroups = $groups->filter(fn ($group) => $this->access->canInputSetoran($request->user(), $group))->values();

        $targets = TahfidzStudentTarget::with(['student:id,name,nis', 'group:id,name'])
            ->whereIn('tahfidz_group_id', $groupIds)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->when($request->filled('group_id'), fn ($q) => $q->where('tahfidz_group_id', $request->group_id))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->student_id))
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $request->semester))
            ->orderBy('target_bulan')
            ->get();

        $members = TahfidzGroupMember::with('student:id,name,nis')
            ->whereIn('tahfidz_group_id', $inputGroups->pluck('id'))
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->where('status', 'aktif')
            ->get()
            ->groupBy('tahfidz_group_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => [
                'id' => $row->student?->id,
                'name' => $row->student?->name,
                'nis' => $row->student?->nis,
            ])->filter(fn ($row) => $row['id'])->values());

        $students = TahfidzGroupMember::with('student:id,name,nis')
            ->whereIn('tahfidz_group_id', $groupIds)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->where('status', 'aktif')
            ->get()->pluck('student')->filter()->unique('id');
        $students = \App\Support\StudentOrder::sortStudents($students);

        // Arah juz ditentukan per halaqah santri itu sendiri: satu pengguna
        // bisa memegang beberapa halaqah lintas satuan pendidikan, sehingga
        // memakai sekolah halaqah pertama saja akan salah untuk yang lain.
        $studentGroupSchool = TahfidzGroupMember::whereIn('tahfidz_group_id', $groupIds)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->where('status', 'aktif')
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->student_id => $groups->firstWhere('id', $row->tahfidz_group_id)?->school_id]);

        $directions = $students->mapWithKeys(function ($student) use ($studentGroupSchool) {
            $schoolId = $studentGroupSchool[(string) $student->id] ?? null;
            $isAlumni = $this->targets->isAlumni($student, $schoolId);

            return [(string) $student->id => [
                'is_alumni' => $isAlumni,
                'direction' => $isAlumni ? 'asc' : 'desc',
                'label' => $isAlumni ? 'Alumni · Juz 1 → 30' : 'Non-alumni · Juz 30 → 1',
            ]];
        });

        $stats = [
            'total' => $targets->count(),
            'students' => $targets->pluck('student_id')->unique()->count(),
            'groups' => $targets->pluck('tahfidz_group_id')->unique()->count(),
            'average_pages' => $targets->whereNotNull('target_halaman')->avg('target_halaman'),
        ];

        // Muqorror yang benar-benar dipakai tiap halaqah, agar jenjang yang
        // berlaku (SD/SMP/SMA) terlihat jelas di layar, bukan tersembunyi.
        $planInfo = $inputGroups->mapWithKeys(function (TahfidzGroup $group) {
            $plan = $this->targets->planForGroup($group);

            return [(string) $group->id => [
                'jenjang' => strtoupper((string) ($this->targets->jenjangForGroup($group) ?? '—')),
                'plan' => $plan?->title,
                'months' => $plan?->months->count() ?? 0,
            ]];
        });

        return view('tahfidz.targets.index', compact('userId', 'groups', 'inputGroups', 'targets', 'students', 'members', 'stats', 'academicYear', 'directions', 'planInfo'));
    }

    public function store(Request $request, string $userId)
    {
        $group = $this->groupFromRequest($request);
        $this->authorizeInput($request, $group);
        $validated = $this->validateTarget($request, $group);
        $validated = $this->applyDirectionDefaults($validated, $group);

        TahfidzStudentTarget::updateOrCreate(
            [
                'student_id' => $validated['student_id'],
                'tahfidz_group_id' => $group->id,
                'academic_year_id' => $group->academic_year_id,
                'semester' => $validated['semester'],
                'target_bulan' => $validated['target_bulan'],
            ],
            [
                'juz_start' => $validated['juz_start'] ?? null,
                'juz_end' => $validated['juz_end'] ?? null,
                'target_halaman' => $validated['target_halaman'] ?? null,
                'target_hadits' => $validated['target_hadits'] ?? 0,
                'assigned_by' => $request->user()?->id,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        $this->progress->recalculateStudent($validated['student_id'], $group->academic_year_id, $group->id, $validated['semester']);

        return back()->with('success', 'Target hafalan disimpan.');
    }

    public function update(Request $request, string $userId, string $id)
    {
        $target = TahfidzStudentTarget::findOrFail($id);
        $group = $target->group;
        $this->authorizeInput($request, $group);
        $validated = $this->validateTarget($request, $group);
        $validated = $this->applyDirectionDefaults($validated, $group);

        $target->update([
            'student_id' => $validated['student_id'],
            'semester' => $validated['semester'],
            'target_bulan' => $validated['target_bulan'],
            'juz_start' => $validated['juz_start'] ?? null,
            'juz_end' => $validated['juz_end'] ?? null,
            'target_halaman' => $validated['target_halaman'] ?? null,
            'target_hadits' => $validated['target_hadits'] ?? 0,
            'assigned_by' => $request->user()?->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->progress->recalculateStudent($target->student_id, $group->academic_year_id, $group->id, $target->semester);

        return back()->with('success', 'Target hafalan diperbarui.');
    }

    /**
     * Ubah target sekaligus untuk banyak santri dalam satu halaqah.
     *
     * Hanya nilai yang diisi yang ditimpa. Juz awal/akhir yang dikosongkan
     * mengikuti arah santri (alumni 1→30, non-alumni 30→1).
     */
    public function bulkUpdate(Request $request, string $userId)
    {
        $group = $this->groupFromRequest($request);
        $this->authorizeInput($request, $group);
        $user = $request->user();

        $validated = $request->validate([
            'tahfidz_group_id' => 'required|exists:tahfidz_groups,id',
            'semester' => 'required|in:ganjil,genap',
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'string',
            'bulan_dari' => 'required|integer|min:1|max:12',
            'bulan_sampai' => 'required|integer|min:1|max:12|gte:bulan_dari',
            'juz_start' => 'nullable|integer|min:1|max:30',
            'juz_end' => 'nullable|integer|min:1|max:30',
            'target_halaman' => 'nullable|numeric|min:0|max:604',
            'target_hadits' => 'nullable|integer|min:0|max:1000',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (isset($validated['juz_start'], $validated['juz_end'])
            && ($validated['juz_start'] ?? null) !== null
            && ($validated['juz_end'] ?? null) !== null
            && $validated['juz_end'] < $validated['juz_start']) {
            return back()->withErrors(['juz_end' => 'Juz akhir tidak boleh lebih kecil dari juz awal.'])->withInput();
        }

        $members = TahfidzGroupMember::with('student:id,name')
            ->where('tahfidz_group_id', $group->id)
            ->whereIn('student_id', $validated['student_ids'])
            ->where('status', 'aktif')
            ->get();

        if ($members->isEmpty()) {
            return back()->withErrors(['student_ids' => 'Tidak ada santri aktif halaqah ini yang dipilih.'])->withInput();
        }

        $notes = $validated['notes'] ?? null;

        TransaksiKunci::jalankan(function () use ($group, $user, $validated, $members, $notes) {
            foreach ($members as $member) {
                $student = $member->student;
                if (! $student) {
                    continue;
                }

                $juzStart = $validated['juz_start'] ?? $this->targets->nextJuzFor($student, $group);
                $juzEnd = $validated['juz_end'] ?? $juzStart;

                foreach (range($validated['bulan_dari'], $validated['bulan_sampai']) as $month) {
                    $payload = [
                        'assigned_by' => $user?->id,
                        'notes' => $notes,
                    ];

                    // Juz/halaman/hadits hanya ditimpa bila memang diisi, agar
                    // target bulan lain tidak ikut terhapus saat ubah massal.
                    if (($validated['juz_start'] ?? null) !== null || ! $this->hasAnyTarget($student->id, $group, $validated['semester'], $month)) {
                        $payload['juz_start'] = $juzStart;
                        $payload['juz_end'] = $juzEnd;
                    }
                    if (($validated['target_halaman'] ?? null) !== null) {
                        $payload['target_halaman'] = $validated['target_halaman'];
                    }
                    if (($validated['target_hadits'] ?? null) !== null) {
                        $payload['target_hadits'] = $validated['target_hadits'];
                    }

                    TahfidzStudentTarget::updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'tahfidz_group_id' => $group->id,
                            'academic_year_id' => $group->academic_year_id,
                            'semester' => $validated['semester'],
                            'target_bulan' => $month,
                        ],
                        $payload
                    );
                }

                $this->progress->recalculateStudent($student->id, $group->academic_year_id, $group->id, $validated['semester']);
            }
        });

        return back()->with('success', sprintf(
            'Target %d santri pada bulan %d–%d berhasil diperbarui.',
            $members->count(),
            $validated['bulan_dari'],
            $validated['bulan_sampai']
        ));
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $target = TahfidzStudentTarget::findOrFail($id);
        $group = $target->group;
        $this->authorizeInput($request, $group);
        $studentId = $target->student_id;
        $semester = $target->semester;
        $target->delete();
        $this->progress->recalculateStudent($studentId, $group->academic_year_id, $group->id, $semester);

        return back()->with('success', 'Target hafalan dihapus.');
    }

    private function validateTarget(Request $request, TahfidzGroup $group): array
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'semester' => 'required|in:ganjil,genap',
            'target_bulan' => 'required|integer|min:1|max:12',
            'juz_start' => 'nullable|integer|min:1|max:30',
            'juz_end' => 'nullable|integer|min:1|max:30|gte:juz_start',
            'target_halaman' => 'nullable|numeric|min:0|max:604',
            'target_hadits' => 'nullable|integer|min:0|max:1000',
            'notes' => 'nullable|string|max:2000',
        ]);

        abort_unless(
            TahfidzGroupMember::where('tahfidz_group_id', $group->id)->where('student_id', $validated['student_id'])->where('status', 'aktif')->exists(),
            422,
            'Santri bukan anggota aktif halaqah ini.'
        );

        return $validated;
    }

    private function applyDirectionDefaults(array $validated, TahfidzGroup $group): array
    {
        if (! empty($validated['juz_start'])) {
            return $validated;
        }

        $student = \App\Models\Student::find($validated['student_id']);
        if (! $student) {
            return $validated;
        }

        $nextJuz = $this->targets->nextJuzFor($student, $group);
        $validated['juz_start'] = $nextJuz;
        $validated['juz_end'] = $validated['juz_end'] ?? $nextJuz;

        return $validated;
    }

    private function hasAnyTarget(string $studentId, TahfidzGroup $group, string $semester, int $month): bool
    {
        return TahfidzStudentTarget::where('student_id', $studentId)
            ->where('tahfidz_group_id', $group->id)
            ->where('academic_year_id', $group->academic_year_id)
            ->where('semester', $semester)
            ->where('target_bulan', $month)
            ->exists();
    }

    private function groupFromRequest(Request $request): TahfidzGroup
    {
        $groupId = $request->input('tahfidz_group_id');
        $group = TahfidzGroup::findOrFail($groupId);
        $schoolId = $request->attributes->get('schoolContextId') ?: $this->access->schoolIdFor($request->user());
        abort_unless(
            $this->access->canViewAllSchools($request->user())
            || (string) $group->school_id === (string) $schoolId,
            403
        );

        return $group;
    }

    private function authorizeInput(Request $request, TahfidzGroup $group): void
    {
        abort_unless($this->access->canInputSetoran($request->user(), $group), 403, 'Anda tidak berwenang mengatur target halaqah ini.');
    }

    private function accessibleGroups(Request $request, ?string $academicYearId)
    {
        $user = $request->user();
        $schoolId = $request->attributes->get('schoolContextId') ?: $this->access->schoolIdFor($user);
        $query = TahfidzGroup::query()->where('is_active', true)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId));

        if (! $this->access->canViewAllSchools($user)) {
            if ($this->access->isSchoolCoordinator($user, $schoolId) || $this->access->isSchoolLeader($user)) {
                $query->where('school_id', $schoolId);
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('teacher_id', $user->id)->orWhere('coordinator_id', $user->id)
                        ->orWhereHas('teachers', fn ($teacher) => $teacher->where('user_id', $user->id)->where('is_active', true));
                });
            }
        }

        return $query->orderBy('name')->get();
    }

    private function authorizeView(Request $request): void
    {
        $user = $request->user();
        $schoolId = $request->attributes->get('schoolContextId') ?: $this->access->schoolIdFor($user);
        abort_unless(
            $this->access->canViewAllSchools($user)
            || $this->access->isSchoolCoordinator($user, $schoolId)
            || $this->access->isSchoolLeader($user)
            || $this->access->isTahfidzTeacher($user)
            || (function_exists('canPermission') && canPermission('tahfidz_view')),
            403,
            'Anda tidak berwenang melihat target Tahfidz.'
        );
    }
}
