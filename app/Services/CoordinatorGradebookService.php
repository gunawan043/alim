<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\TeacherAdminBook;
use App\Models\User;
use Illuminate\Support\Collection;/**
 * Buku nilai milik guru rumpun yang dikoordinasikan seorang koordinator.
 *
 * Dipisah dari Menu Guru (yang selalu lingkup pribadi) agar buku nilai
 * koordinator tidak bercampur dengan buku guru lain: koordinator tahfidz
 * hanya melihat buku guru tahfidz, koordinator guru agama hanya guru agama,
 * dan seterusnya. Rumpun mapel dibaca dari {@see SubjectGroupResolver}.
 *
 * Hanya membaca — tidak pernah membuat buku baru.
 */
class CoordinatorGradebookService
{
    public function __construct(private readonly SubjectGroupResolver $resolver) {}

    /**
     * Rumpun yang dikoordinasikan user di sekolah ini (dan punya guru).
     *
     * @return Collection<int, \App\Models\SubjectGroup>
     */
    public function groupsFor(User|string|null $user, ?string $schoolId): Collection
    {
        if (! $user) {
            return collect();
        }

        return $this->resolver->coordinatorGroupsForUser($user)
            ->filter(fn ($group) => $this->teacherIdsForGroup($group, $schoolId) !== [])
            ->values();
    }

    public function isCoordinator(User|string|null $user, ?string $schoolId): bool
    {
        return $this->groupsFor($user, $schoolId)->isNotEmpty();
    }

    /**
     * Baris buku nilai guru rumpun, dikelompokkan per rumpun.
     *
     * @return Collection<int, array{group: \App\Models\SubjectGroup, rows: Collection<int, array<string, mixed>>}>
     */
    public function rowsByGroup(User|string|null $user, ?string $schoolId, ?string $academicYearId = null, ?string $semester = null): Collection
    {
        return $this->groupsFor($user, $schoolId)
            ->map(fn ($group) => [
                'group' => $group,
                'rows' => $this->rowsForGroup($group, $schoolId, $academicYearId, $semester),
            ])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rowsForGroup($group, ?string $schoolId, ?string $academicYearId = null, ?string $semester = null): Collection
    {
        $teacherIds = $this->teacherIdsForGroup($group, $schoolId);
        $subjectIds = $this->resolver->subjectIdsInGroup($group);

        if ($teacherIds === [] || $subjectIds === []) {
            return collect();
        }

        $academicYearId ??= AcademicYear::where('is_active', true)->value('id');
        $semester ??= app(AcademicPeriodService::class)->semesterForId($academicYearId);

        return TeacherAdminBook::query()
            ->with(['subject:id,name', 'studyGroup:id,name', 'teacher:id,name'])
            ->whereIn('teacher_id', $teacherIds)
            ->whereIn('subject_id', $subjectIds)
            ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
            ->when($academicYearId, fn ($query) => $query->where('academic_year_id', $academicYearId))
            ->when($semester, fn ($query) => $query->where('semester', $semester))
            ->get()
            ->unique(fn (TeacherAdminBook $book) => $book->subject_id.'|'.$book->study_group_id.'|'.$book->academic_year_id.'|'.$book->semester)
            ->sortBy(fn (TeacherAdminBook $book) => ($book->teacher?->name ?? '').'|'.($book->studyGroup?->name ?? '').'|'.($book->subject?->name ?? ''))
            ->values()
            ->map(fn (TeacherAdminBook $book) => [
                'book' => $book,
                'teacher_id' => $book->teacher_id,
                'teacher_name' => $book->teacher?->name ?? '—',
                'subject_name' => $book->subject?->name ?? '—',
                'study_group_name' => $book->studyGroup?->name ?? '—',
                'semester' => $book->semester,
            ]);
    }

    /**
     * Apakah guru ini termasuk guru di rumpun yang dikoordinasikan user.
     */
    public function coordinatorMayViewBooks(User|string|null $user, string $teacherId, ?string $schoolId): bool
    {
        return $this->groupsFor($user, $schoolId)
            ->contains(fn ($group) => in_array((string) $teacherId, array_map('strval', $this->teacherIdsForGroup($group, $schoolId)), true));
    }

    /**
     * @return array<int, string>
     */
    private function teacherIdsForGroup($group, ?string $schoolId): array
    {
        return $this->resolver->teacherIdsForGroup($group, $schoolId);
    }
}
