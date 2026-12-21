<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\DormitoryResident;
use App\Models\HumasSlider;
use App\Models\WaliSantri;
use App\Services\Media\SliderImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/mobile/v1/{userId}/wali/sliders — slider Beranda wali.
 *
 * Aturan tampil (mengikuti satuan kerja pembuat slide):
 * - Slide global (super admin/humas) → semua wali.
 * - Slide sekolah → wali yang punya anak di sekolah itu.
 * - Slide asrama  → wali yang anaknya penghuni asrama itu.
 *
 * Maksimal 10 slide, urut sort_order lalu terbaru. Gunakan ?student_id=
 * untuk melihat slider milik satu anak saja.
 */
class SliderController extends Controller
{
    private const MAX_SLIDES = 10;

    public function index(Request $request): JsonResponse
    {
        $links = WaliSantri::with('student:id,name,school_id')
            ->where('user_id', $request->user()->id)
            ->operational()
            ->get();

        if ($request->filled('student_id')) {
            $links = $links->where('student_id', $request->string('student_id')->toString())->values();

            if ($links->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'error' => ['code' => 'STUDENT_NOT_FOUND', 'message' => 'Santri tidak ditemukan atau bukan anak Anda.'],
                ], 404);
            }
        }

        $studentIds = $links->pluck('student_id')->unique()->values();
        $schoolIds = $links->pluck('school_id')->filter()->unique()->values();

        $dormitoryIds = DormitoryResident::whereIn('student_id', $studentIds)
            ->where('is_active', true)
            ->pluck('dormitory_id')
            ->filter()
            ->unique()
            ->values();

        $sliders = HumasSlider::query()
            ->with(['school:id,name', 'dormitory:id,name'])
            ->published()
            ->where(function (Builder $query) use ($schoolIds, $dormitoryIds) {
                $query->where(fn (Builder $global) => $global
                    ->whereNull('school_id')
                    ->whereNull('dormitory_id'));

                if ($schoolIds->isNotEmpty()) {
                    $query->orWhere(fn (Builder $school) => $school
                        ->whereNull('dormitory_id')
                        ->whereIn('school_id', $schoolIds));
                }

                if ($dormitoryIds->isNotEmpty()) {
                    $query->orWhere(fn (Builder $dorm) => $dorm
                        ->whereNotNull('dormitory_id')
                        ->whereIn('dormitory_id', $dormitoryIds));
                }
            })
            ->orderBy('sort_order')
            ->latest('published_at')
            ->limit(self::MAX_SLIDES)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'sliders' => $sliders->values()->map(fn (HumasSlider $slider, int $index) => [
                    'id' => $slider->id,
                    'title' => $slider->title,
                    'image_url' => $slider->image_url,
                    'width' => SliderImageService::WIDTH,
                    'height' => SliderImageService::HEIGHT,
                    'aspect_ratio' => round(SliderImageService::RATIO, 4),
                    'link_url' => $slider->link_url,
                    // true → aplikasi mewarnai ulang gambar sesuai tema anak (putra/putri).
                    'adapt_theme' => (bool) $slider->adapt_theme,
                    'scope' => $slider->dormitory_id ? 'asrama' : ($slider->school_id ? 'sekolah' : 'global'),
                    'school' => $slider->school ? ['id' => $slider->school->id, 'name' => $slider->school->name] : null,
                    'dormitory' => $slider->dormitory ? ['id' => $slider->dormitory->id, 'name' => $slider->dormitory->name] : null,
                    'sort_order' => (int) $slider->sort_order,
                    'index' => $index,
                    'starts_at' => $slider->starts_at?->toIso8601String(),
                    'ends_at' => $slider->ends_at?->toIso8601String(),
                ])->all(),
                'total' => $sliders->count(),
                'max' => self::MAX_SLIDES,
                'student_ids' => $studentIds->values()->all(),
            ],
        ]);
    }
}
