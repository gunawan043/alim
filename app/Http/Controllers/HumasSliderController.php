<?php

namespace App\Http\Controllers;

use App\Models\HumasSlider;
use App\Services\Media\SliderImageService;
use App\Support\SliderScope;
use App\Support\TransaksiKunci;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Kelola Slider Beranda aplikasi mobile (rasio 150:61).
 *
 * Wewenang mengikuti satuan kerja (lihat App\Support\SliderScope):
 * Super Admin & Humas Personalia mengelola semua slide; Waka/TU/Satuan
 * Pendidikan mengelola slide sekolahnya; pengurus Asrama mengelola slide
 * asramanya. Tidak ada lintas satuan kerja.
 */
class HumasSliderController extends Controller
{
    /** Sama dengan Api\Mobile\V1\SliderController::MAX_SLIDES. */
    private const MAX_SLIDES = 10;

    public function __construct(private readonly SliderScope $scope) {}

    public function index(Request $request, string $userId)
    {
        $user = $request->user();
        $context = $this->scope->contextFor($user);

        abort_unless($this->scope->canManage($user) && $context !== null, 403,
            'Anda tidak memiliki akses untuk mengelola slider Beranda.');

        $base = $this->baseQuery($user, $context);

        $sliders = (clone $base)
            ->with(['school:id,name', 'dormitory:id,name', 'creator:id,name'])
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString();

        $stats = [
            'total' => (clone $base)->count(),
            'published' => (clone $base)->where('status', 'published')->count(),
            'draft' => (clone $base)->where('status', 'draft')->count(),
        ];

        // Urutan dihitung atas seluruh daftar, bukan per halaman: tombol
        // naik/turun dulu memakai $loop->first/last sehingga item pertama di
        // halaman 2 tidak bisa dinaikkan.
        $orderedIds = (clone $base)->orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id);

        // Aplikasi hanya mengambil MAX_SLIDES slide teratas; slide terbit di
        // luar itu pasti tidak tampil.
        $visibleIds = (clone $base)->published()
            ->orderBy('sort_order')->latest('published_at')
            ->limit(self::MAX_SLIDES)
            ->pluck('id')->map(fn ($id) => (string) $id)->all();

        return view('humas.sliders.index', [
            'userId' => $userId,
            'sliders' => $sliders,
            'stats' => $stats,
            'positions' => $orderedIds->flip()->map(fn ($index) => $index + 1)->all(),
            'firstId' => $orderedIds->first(),
            'lastId' => $orderedIds->last(),
            'visibleIds' => $visibleIds,
            'canReorder' => ! $request->filled('status'),
            'scopeLabel' => $context['label'],
            'isGlobalManager' => $context['global'],
            'maxSlides' => self::MAX_SLIDES,
        ]);
    }

    public function store(Request $request, string $userId)
    {
        $user = $request->user();
        $context = $this->scope->contextFor($user);

        abort_unless($this->scope->canManage($user) && $context !== null, 403,
            'Anda tidak memiliki akses untuk mengelola slider Beranda.');

        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:6144',
            'link_url' => 'nullable|string|max:500|url',
            'adapt_theme' => 'nullable|boolean',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after:starts_at',
        ]);

        $path = app(SliderImageService::class)->store($request->file('image'), 'sliders', 'image');

        try {
            TransaksiKunci::jalankan(function () use ($validated, $path, $context, $user, $request) {
                HumasSlider::create([
                    'work_unit_id' => $context['work_unit_id'],
                    'school_id' => $context['school_id'],
                    'dormitory_id' => $context['dormitory_id'],
                    'title' => $validated['title'] ?? null,
                    'image_path' => $path,
                    'link_url' => $validated['link_url'] ?? null,
                    'adapt_theme' => $request->boolean('adapt_theme'),
                    'status' => 'draft',
                    'sort_order' => (int) HumasSlider::max('sort_order') + 1,
                    'starts_at' => $validated['starts_at'] ?? null,
                    'ends_at' => $validated['ends_at'] ?? null,
                    'created_by' => $user->id,
                ]);
            });
        } catch (\Throwable $exception) {
            app(SliderImageService::class)->delete($path);

            throw $exception;
        }

        return back()->with('success', 'Slider disimpan sebagai draft. Terbitkan agar tampil di Beranda mobile.');
    }

    public function update(Request $request, string $userId, string $id)
    {
        $user = $request->user();
        $slider = HumasSlider::findOrFail($id);

        abort_unless($this->scope->canManageSlider($user, $slider), 403,
            'Anda hanya dapat mengelola slider satuan kerja Anda.');

        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:6144',
            'link_url' => 'nullable|string|max:500|url',
            'adapt_theme' => 'nullable|boolean',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after:starts_at',
        ]);

        $newPath = $request->hasFile('image')
            ? app(SliderImageService::class)->store($request->file('image'), 'sliders', 'image')
            : null;

        $oldPath = $slider->image_path;

        try {
            $adaptTheme = $request->boolean('adapt_theme');
            TransaksiKunci::jalankan(function () use ($slider, $validated, $newPath, $adaptTheme) {
                $slider->update([
                    'title' => $validated['title'] ?? null,
                    'link_url' => $validated['link_url'] ?? null,
                    'adapt_theme' => $adaptTheme,
                    'starts_at' => $validated['starts_at'] ?? null,
                    'ends_at' => $validated['ends_at'] ?? null,
                    'image_path' => $newPath ?? $slider->image_path,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newPath) {
                app(SliderImageService::class)->delete($newPath);
            }

            throw $exception;
        }

        if ($newPath && $newPath !== $oldPath) {
            app(SliderImageService::class)->delete($oldPath);
        }

        return back()->with('success', 'Slider diperbarui.');
    }

    public function publish(Request $request, string $userId, string $id)
    {
        $slider = HumasSlider::findOrFail($id);

        abort_unless($this->scope->canManageSlider($request->user(), $slider), 403,
            'Anda hanya dapat mengelola slider satuan kerja Anda.');

        $slider->update([
            'status' => 'published',
            'published_at' => $slider->published_at ?? now(),
        ]);

        return back()->with('success', 'Slider diterbitkan dan tampil di Beranda mobile.');
    }

    public function unpublish(Request $request, string $userId, string $id)
    {
        $slider = HumasSlider::findOrFail($id);

        abort_unless($this->scope->canManageSlider($request->user(), $slider), 403,
            'Anda hanya dapat mengelola slider satuan kerja Anda.');

        $slider->update(['status' => 'draft']);

        return back()->with('success', 'Slider ditarik dari Beranda mobile.');
    }

    public function reorder(Request $request, string $userId, string $id)
    {
        $slider = HumasSlider::findOrFail($id);

        abort_unless($this->scope->canManageSlider($request->user(), $slider), 403,
            'Anda hanya dapat mengelola slider satuan kerja Anda.');

        $validated = $request->validate([
            'direction' => 'required|in:up,down',
        ]);

        $context = $this->scope->contextFor($request->user());
        $siblings = $this->baseQuery($request->user(), $context)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'sort_order']);

        $index = $siblings->search(fn (HumasSlider $item) => (string) $item->id === (string) $slider->id);
        $target = $validated['direction'] === 'up' ? $index - 1 : $index + 1;

        if ($index === false || $target < 0 || $target >= $siblings->count()) {
            return back();
        }

        $other = $siblings[$target];

        TransaksiKunci::jalankan(function () use ($slider, $other) {
            $sliderOrder = $slider->sort_order;
            $slider->update(['sort_order' => $other->sort_order]);
            $other->update(['sort_order' => $sliderOrder]);
        });

        return back()->with('success', 'Urutan slider diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $slider = HumasSlider::findOrFail($id);

        abort_unless($this->scope->canManageSlider($request->user(), $slider), 403,
            'Anda hanya dapat mengelola slider satuan kerja Anda.');

        $slider->delete();

        return back()->with('success', 'Slider dihapus.');
    }

    /**
     * Daftar slider yang boleh dilihat pengelola: global (super admin/humas)
     * atau milik satuan kerjanya sendiri.
     *
     * @param  array<string, mixed>  $context
     */
    private function baseQuery($user, array $context): Builder
    {
        $query = HumasSlider::query();

        if ($context['global']) {
            return $query;
        }

        if ($context['dormitory_id']) {
            return $query->where('dormitory_id', $context['dormitory_id']);
        }

        return $query->whereNull('dormitory_id')
            ->where('school_id', $context['school_id']);
    }
}
