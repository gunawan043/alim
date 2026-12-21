<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Kaldik;
use App\Models\School;
use App\Models\Student;
use App\Models\WaliSantri;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KalenderController extends Controller
{
    /** Tanpa bulan/tahun → agenda mendatang selama rentang ini. */
    private const UPCOMING_DAYS = 120;

    private const MAX_EVENTS = 300;

    // ── GET /api/mobile/v1/kalender ────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $month = (int) $request->query('month');
        $year = (int) $request->query('year');

        $studentIds = WaliSantri::where('user_id', $user->id)
            ->operational()
            ->pluck('student_id');

        // Satuan pendidikan anak (bila sudah punya). Kaldik pondok (work_unit_id = null)
        // selalu ikut, ditambah Kaldik/agenda satuan pendidikan tiap anak.
        $schoolIds = Student::whereIn('id', $studentIds)->whereNotNull('school_id')->pluck('school_id');
        $workUnitIds = School::whereIn('id', $schoolIds)->whereNotNull('work_unit_id')->pluck('work_unit_id')->unique();

        // Agenda pribadi staf (visibility=pribadi) hanya untuk pemiliknya — jangan ke wali.
        $query = Kaldik::with(['workUnit:id,name'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('visibility')->orWhere('visibility', '!=', Kaldik::VISIBILITY_PRIBADI))
            ->where(fn ($q) => $q->whereNull('work_unit_id')->orWhereIn('work_unit_id', $workUnitIds));

        // Rentang tanggal, bukan satu tahun ajaran: tahun ajaran disimpan per semester,
        // jadi filter tahun ajaran aktif menyembunyikan agenda semester berikutnya.
        if ($month >= 1 && $month <= 12 && $year >= 2000) {
            $startDate = sprintf('%04d-%02d-01', $year, $month);
            $endDate = date('Y-m-t', strtotime($startDate));
        } else {
            $startDate = now()->toDateString();
            $endDate = now()->addDays(self::UPCOMING_DAYS)->toDateString();
        }
        $query->where('start_date', '<=', $endDate)
            ->where(fn ($q) => $q->where('start_date', '>=', $startDate)->orWhere('end_date', '>=', $startDate));

        $records = $query->orderBy('start_date')->limit(self::MAX_EVENTS)->get()->map(fn ($k) => [
            'id' => $k->id,
            'name' => $k->name,
            'category' => $k->category,
            'category_label' => ($k->category === Kaldik::CATEGORY_AGENDA) ? 'Agenda Kegiatan' : 'Kaldik',
            'type' => $k->type,
            'type_label' => match ($k->type) {
                'tahunan' => 'Tahunan',
                'mid_semester' => 'Mid Semester',
                default => ucfirst($k->type ?? ''),
            },
            'color' => $k->color,
            'start_date' => $k->start_date?->toDateString(),
            'end_date' => $k->end_date?->toDateString(),
            'description' => $k->description,
            'work_unit' => $k->workUnit ? ['id' => $k->workUnit->id, 'name' => $k->workUnit->name] : null,
            'source' => $k->work_unit_id ? ($k->workUnit?->name ?? 'Satuan pendidikan') : 'Pondok',
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'kalender' => $records,
                'total' => $records->count(),
            ],
        ]);
    }
}
