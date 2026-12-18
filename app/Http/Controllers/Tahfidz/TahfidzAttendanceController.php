<?php

namespace App\Http\Controllers\Tahfidz;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\TahfidzGroup;
use App\Services\Tahfidz\HalaqahAttendance;
use App\Services\TahfidzAccess;
use Illuminate\Http\Request;

class TahfidzAttendanceController extends Controller
{
    public function __construct(
        private readonly TahfidzAccess $access,
        private readonly HalaqahAttendance $attendance,
    ) {}

    public function index(Request $request, string $userId)
    {
        $this->authorizeView($request);

        $academicYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::orderByDesc('start_date')->first();
        $groups = $this->accessibleGroups($request, $academicYear?->id);
        $groupId = $request->input('group_id', $groups->first()?->id);
        $group = $groups->firstWhere('id', $groupId);

        $data = $group ? $this->attendance->forGroup($request, $group) : [];

        return view('tahfidz.attendance.index', $data + compact('userId', 'groups', 'group', 'academicYear'));
    }

    public function store(Request $request, string $userId)
    {
        $request->validate(['tahfidz_group_id' => 'required|string|exists:tahfidz_groups,id']);
        $group = TahfidzGroup::findOrFail($request->input('tahfidz_group_id'));
        $result = $this->attendance->save($request, $group);
        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return redirect()->route('user.tahfidz.attendance.index', [
            'userId' => $userId,
            'group_id' => $group->id,
            'date' => $result['date'],
            'session_type' => $result['session_type'],
            'tab' => 'input',
        ])->with('success', $result['message']);
    }

    private function accessibleGroups(Request $request, ?string $academicYearId)
    {
        $user = $request->user();
        $schoolId = $request->attributes->get('schoolContextId') ?: $user?->employment?->school_id;
        $query = TahfidzGroup::with(['school:id,name', 'studyGroup:id,name'])
            ->where('is_active', true)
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
        $schoolId = $request->attributes->get('schoolContextId') ?: $user?->employment?->school_id;

        abort_unless(
            $this->access->canViewAllSchools($user)
            || $this->access->isSchoolCoordinator($user, $schoolId)
            || $this->access->isSchoolLeader($user)
            || $this->access->isTahfidzTeacher($user)
            || (function_exists('canPermission') && canPermission('tahfidz_view')),
            403,
            'Anda tidak berwenang melihat absensi halaqah.'
        );
    }
}
