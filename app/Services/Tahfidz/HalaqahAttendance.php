<?php

namespace App\Services\Tahfidz;

use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupAttendance;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSchedule;
use App\Services\TahfidzAccess;
use App\Services\TahfidzGradebookService;
use App\Services\TahfidzPresenceService;
use App\Support\TransaksiKunci;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HalaqahAttendance
{
    public const SESSIONS = [
        'setoran' => 'Setoran', 'murajaah' => 'Murajaah', 'tasmi' => 'Tasmi’',
        'evaluasi' => 'Evaluasi', 'tikror' => 'Tikror',
    ];

    public function __construct(
        private readonly TahfidzAccess $access,
        private readonly TahfidzGradebookService $books,
        private readonly TahfidzPresenceService $presenceService,
    ) {}

    public function forGroup(Request $request, TahfidzGroup $group, bool $readOnly = false): array
    {
        try {
            $date = Carbon::parse($request->input('date', $request->input('attendance_date', now()->toDateString())));
        } catch (\Throwable) {
            $date = now();
        }
        $dateString = $date->toDateString();

        $sessionType = in_array($request->input('session_type'), array_keys(self::SESSIONS), true)
            ? $request->input('session_type')
            : 'setoran';

        $monthInput = (string) $request->input('month', $date->format('Y-m'));
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthInput) ? $monthInput : $date->format('Y-m');
        $tab = in_array($request->input('tab'), ['input', 'riwayat', 'rekap'], true)
            ? $request->input('tab')
            : 'input';

        $members = $this->books->activeMembers($group, $group->academic_year_id, $group->school_id)
            ->map(fn ($row) => (object) [
                'student_id' => $row['student_id'],
                'student' => (object) ['id' => $row['student_id'], 'name' => $row['name'], 'nis' => $row['nis']],
                'class_name' => $row['study_group_name'],
            ])->values();
        $classNames = $members->pluck('class_name')->filter()->unique()->sort(SORT_NATURAL)->values();
        $canInput = ! $readOnly && $this->access->canInputSetoran($request->user(), $group);
        $presence = $this->presenceService->forStudents($members->pluck('student_id'), $date);
        if ($sessionType !== 'setoran') {
            $presence = $presence->reject(fn ($row) => $row['source'] === 'tahfidz');
        }
        $allRecords = TahfidzGroupAttendance::where('tahfidz_group_id', $group->id)
            ->where('academic_year_id', $group->academic_year_id)
            ->whereIn('student_id', $members->pluck('student_id'))
            ->where('session_type', $sessionType)
            ->orderByDesc('attendance_date')
            ->get(['student_id', 'attendance_date', 'status', 'notes']);
        $attendance = $allRecords->filter(fn ($row) => $row->attendance_date->toDateString() === $dateString)
            ->keyBy('student_id');

        $schedule = TahfidzSchedule::where('tahfidz_group_id', $group->id)
            ->where('day_of_week', $date->dayOfWeekIso)
            ->where('is_active', true)
            ->where(function ($query) use ($dateString) {
                $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $dateString);
            })
            ->where(function ($query) use ($dateString) {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $dateString);
            })
            ->orderBy('time_start')
            ->first();

        $holiday = DB::table('academic_calendars')
            ->where(function ($query) use ($group) {
                $query->where('school_id', $group->school_id)->orWhere('is_all_schools', 1);
            })
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->where('event_type', 'like', 'libur%')
            ->first();

        $stats = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'belum_setor' => 0, 'belum_siap' => 0];
        foreach ($members as $member) {
            $presenceRow = $presence->get((string) $member->student_id);
            $status = $attendance->get($member->student_id)?->status
                ?? ($presenceRow['attendance_status'] ?? null)
                ?? 'belum_setor';

            if (array_key_exists($status, $stats)) {
                $stats[$status]++;
            }
        }

        $monthOptions = $allRecords
            ->toBase()
            ->map(fn ($record) => $record->attendance_date->format('Y-m'))
            ->push($month)
            ->unique()
            ->sortDesc()
            ->values();

        $history = $allRecords
            ->groupBy(fn ($record) => $record->attendance_date->format('Y-m-d'))
            ->map(fn (Collection $rows, string $recordDate) => (object) [
                'date' => Carbon::parse($recordDate),
                'hadir' => $rows->where('status', 'hadir')->count(),
                'izin' => $rows->where('status', 'izin')->count(),
                'sakit' => $rows->where('status', 'sakit')->count(),
                'alpa' => $rows->where('status', 'alpa')->count(),
                'belum_setor' => $rows->where('status', 'belum_setor')->count(),
                'belum_siap' => $rows->where('status', 'belum_siap')->count(),
                'total' => $rows->count(),
            ])
            ->sortByDesc(fn ($row) => $row->date)
            ->values();

        $monthRecords = $allRecords->filter(
            fn ($record) => $record->attendance_date->format('Y-m') === $month
        );

        $meetingDates = $monthRecords
            ->toBase()
            ->map(fn ($record) => $record->attendance_date->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values();

        $recordsByStudent = $monthRecords->groupBy('student_id');

        $recapRows = $members->map(function ($member) use ($recordsByStudent, $meetingDates) {
            $studentRecords = ($recordsByStudent->get($member->student_id) ?? collect())
                ->keyBy(fn ($record) => $record->attendance_date->format('Y-m-d'));

            $perMeeting = $meetingDates->map(function ($meetingDate) use ($studentRecords) {
                $record = $studentRecords->get($meetingDate);

                return [
                    'date' => $meetingDate,
                    'raw' => $record?->status,
                    'letter' => match ($record?->status) {
                        'hadir' => 'H',
                        'izin' => 'I',
                        'sakit' => 'S',
                        'alpa' => 'A',
                        'belum_setor' => 'B',
                        'belum_siap' => 'N',
                        default => '–',
                    },
                ];
            });

            $hadir = $studentRecords->where('status', 'hadir')->count();
            $totalMeetings = $meetingDates->count();

            return (object) [
                'student' => $member->student,
                'class_name' => $member->class_name,
                'per_meeting' => $perMeeting,
                'hadir' => $hadir,
                'izin' => $studentRecords->where('status', 'izin')->count(),
                'sakit' => $studentRecords->where('status', 'sakit')->count(),
                'alpa' => $studentRecords->where('status', 'alpa')->count(),
                'belum_setor' => $studentRecords->where('status', 'belum_setor')->count(),
                'belum_siap' => $studentRecords->where('status', 'belum_siap')->count(),
                'total_meetings' => $totalMeetings,
                'percentage' => $totalMeetings > 0 ? round(($hadir / $totalMeetings) * 100, 1) : 0,
            ];
        });

        $recapTotals = [
            'hadir' => $recapRows->sum('hadir'),
            'izin' => $recapRows->sum('izin'),
            'sakit' => $recapRows->sum('sakit'),
            'alpa' => $recapRows->sum('alpa'),
            'belum_setor' => $recapRows->sum('belum_setor'),
            'belum_siap' => $recapRows->sum('belum_siap'),
            'meetings' => $meetingDates->count(),
        ];

        return compact(
            'date', 'dateString', 'sessionType', 'month', 'tab', 'members', 'attendance',
            'presence', 'schedule', 'holiday', 'stats', 'history', 'monthOptions', 'meetingDates',
            'recapRows', 'recapTotals', 'canInput', 'allRecords', 'classNames'
        );
    }

    public function save(Request $request, TahfidzGroup $group): array
    {
        abort_unless($group->is_active && $this->access->canInputSetoran($request->user(), $group),
            403, 'Anda tidak berwenang mengisi absensi halaqah ini.');

        $validated = $request->validate([
            'attendance_date' => 'required|date_format:Y-m-d',
            'session_type' => ['required', Rule::in(array_keys(self::SESSIONS))],
            'statuses' => 'required|array',
            'statuses.*' => 'required|in:hadir,izin,sakit,alpa,belum_setor,belum_siap',
            'notes' => 'nullable|array',
            'notes.*' => 'nullable|string|max:1000',
        ]);

        $memberIds = TahfidzGroupMember::where('tahfidz_group_id', $group->id)
            ->where('academic_year_id', $group->academic_year_id)
            ->whereIn('status', TahfidzGradebookService::ACTIVE_MEMBER_STATUSES)
            ->pluck('student_id')->all();
        $statuses = array_intersect_key($validated['statuses'], array_flip($memberIds));
        abort_if($statuses === [], 422, 'Tidak ada anggota aktif dalam data presensi.');

        TransaksiKunci::jalankan(function () use ($validated, $group, $statuses, $request) {
            foreach ($statuses as $studentId => $status) {
                $existing = TahfidzGroupAttendance::where('tahfidz_group_id', $group->id)
                    ->where('student_id', $studentId)
                    ->where('session_type', $validated['session_type'])
                    ->whereDate('attendance_date', $validated['attendance_date'])
                    ->first();

                $payload = [
                    'academic_year_id' => $group->academic_year_id,
                    'status' => $status,
                    'notes' => $validated['notes'][$studentId] ?? null,
                    'recorded_by' => $request->user()?->id,
                ];

                if ($existing) {
                    $existing->update($payload);
                } else {
                    TahfidzGroupAttendance::create(array_merge($payload, [
                        'tahfidz_group_id' => $group->id,
                        'student_id' => $studentId,
                        'attendance_date' => $validated['attendance_date'],
                        'session_type' => $validated['session_type'],
                    ]));
                }
            }
        });

        return [
            'saved' => true,
            'saved_count' => count($statuses),
            'message' => 'Absensi halaqah tersimpan.',
            'saved_at' => now()->format('H:i'),
            'date' => $validated['attendance_date'],
            'session_type' => $validated['session_type'],
        ];
    }
}
