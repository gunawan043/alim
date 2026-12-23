<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\User;
use App\Services\Dashboard\DashboardAnalyticsService;
use App\Services\Dashboard\DashboardCalendarService;
use App\Services\Dashboard\DashboardContextService;
use App\Services\Dashboard\DashboardPresenter;
use App\Services\Dashboard\DashboardProfile;
use App\Services\SchoolGroupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Base Dashboard per ROLE.
 *
 * Setiap role punya 1 controller turunan + 1 config + 1 view dispatcher.
 * Widget yang ditampilkan adalah gabungan (merge, deduplicated) dari:
 *   1. Widget jabatan struktural  (gtk_employments.jabatan_id → structural_positions.code)
 *   2. Widget tugas tambahan      (gtk_additional_tasks.nama_tugas, bisa multiple)
 *
 * Konteks sekolah di-resolve berurutan: school context middleware → gtk_employments
 * → session → work unit (SchoolGroupService), supaya data tidak bocor lintas sekolah.
 */
abstract class DashboardController extends Controller
{
    /** Prefix cache key per role, mis. 'dashboard.sp' */
    protected string $cachePrefix = 'dashboard';

    /** TTL cache widget dalam detik (0 = nonaktif). Bisa dioverride controller turunan. */
    protected int $cacheTtl = 300;

    /** School id hasil resolusi konteks (dipakai semua partial). */
    protected ?string $resolvedSchoolId = null;

    /** true = dashboard lintas unit (mis. Pimpinan/Super Admin); tanpa filter sekolah. */
    protected bool $globalScope = false;

    /** Label jabatan aktif (dipakai welcome banner). */
    protected string $activeJabatanLabel = '';

    /** Fingerprint scope (jabatan + tugas) — dipakai di cache key. */
    protected string $activeScopeKey = '';

    /** Config role aktif; dipakai memilih jabatan yang relevan saat rangkap. */
    protected array $activeConfig = [];

    /** @var array<string, array<int, string>> */
    protected array $jabatanCodeMemo = [];

    /** Slug role, dipakai untuk config + view path. Contoh: 'satuan-pendidikan' */
    abstract protected function getRoleSlug(): string;

    /** Nama role spatie (guard_name web). Contoh: 'Satuan Pendidikan' */
    abstract protected function getRoleLabel(): string;

    public function index(Request $request)
    {
        $user = Auth::user();

        // 1. Cek akses dashboard (dapat dioverride controller turunan).
        if (! $user instanceof User || ! $this->canAccessDashboard($user)) {
            abort(403, 'Anda tidak memiliki akses ke dashboard ini.');
        }

        // 2. Load config role
        $config = $this->loadConfig();
        $this->activeConfig = $config;

        // 3. Deteksi jabatan struktural + tugas tambahan
        $jabatanCode = $this->detectJabatanCode($user);
        $tugasTambahan = $this->detectTugasTambahan($user);

        // 4. Resolve widget = jabatan utama + jabatan rangkap + tugas tambahan (deduplicated)
        $widgets = $this->resolveWidgets($config, $jabatanCode, $tugasTambahan);
        foreach ($this->jabatanCodes($user) as $extraCode) {
            if ($extraCode !== $jabatanCode && isset($config['jabatan'][$extraCode]['widgets'])) {
                $widgets = array_values(array_unique(array_merge($widgets, $config['jabatan'][$extraCode]['widgets'])));
            }
        }

        $jabatanLabel = $config['jabatan'][$jabatanCode]['label']
            ?? $config['default']['label']
            ?? $this->getRoleLabel();

        // 5. Konteks yang dibutuhkan partial
        $this->activeJabatanLabel = $jabatanLabel;
        $this->activeScopeKey = substr(md5($jabatanCode.'|'.implode('|', $tugasTambahan)), 0, 10);
        $this->resolvedSchoolId = $this->globalScope ? null : $this->resolveSchoolId($request, $user);

        // 6. Load data tiap widget via partial (cache + error handling per widget)
        $data = $this->loadWidgetsData($widgets, $user);

        // 7. Kelompokkan widget ke section (Ringkasan, Akademik, dll)
        $sections = $this->groupWidgets($widgets, $data, $config);

        // 8. Konteks analitik bersama (filter, info carousel, broadcast, KPI)
        $profiles = $this->presentationProfiles($user, $jabatanCode, $tugasTambahan);
        $dashboard = $this->buildAnalyticsContext($request, $user, $jabatanLabel, $profiles);

        return view("dashboard.{$this->getRoleSlug()}.index", [
            'user' => $user,
            'roleSlug' => $this->getRoleSlug(),
            'jabatanCode' => $jabatanCode,
            'jabatanLabel' => $jabatanLabel,
            'tugasTambahan' => $tugasTambahan,
            'widgets' => $widgets,
            'sections' => $sections,
            'data' => $data,
            'config' => $config,
            'viewPath' => "dashboard.{$this->getRoleSlug()}",
            'dashboard' => $dashboard,
        ]);
    }

    /**
     * Bangun konteks analitik: filter, carousel info, broadcast, dan paket data.
     * Gagal pada satu bagian tidak boleh mematikan dashboard.
     */
    protected function buildAnalyticsContext(Request $request, User $user, string $jabatanLabel, ?array $profiles = null): array
    {
        $profiles ??= [$this->getRoleSlug()];

        $contextService = app(DashboardContextService::class);
        $analyticsService = app(DashboardAnalyticsService::class);

        try {
            $filters = array_merge($contextService->filters($request, $user), $this->analyticsScope($user));
            $infoSlides = $contextService->infoSlides($user, $filters);
            $broadcasts = $contextService->pendingBroadcasts($user, $filters);
            $analytics = $analyticsService->build($this->getRoleSlug(), $filters, $user, DashboardProfile::groups($profiles));
            $presented = app(DashboardPresenter::class)
                ->present($profiles, $analytics, $filters, $user);

            $calendarService = app(DashboardCalendarService::class);
            $calendar = [
                'kaldik' => $calendarService->kaldik($filters),
                'prayer' => $calendarService->prayerTimes($filters),
            ];
        } catch (\Throwable $e) {
            Log::warning('Dashboard analytics context failed: '.$e->getMessage());

            $filters = [
                'academic_year_id' => null, 'academic_year' => null,
                'academic_year_name' => null, 'semester' => null,
                'school_id' => null, 'school' => null, 'school_locked' => false,
                'school_ids' => [], 'grade_level_id' => null, 'grade_level' => null,
                'grade_levels' => collect(), 'schools' => collect(),
                'academic_years' => collect(), 'period_label' => 'Periode belum tersedia',
                'updated_at' => null,
            ];
            $infoSlides = collect();
            $broadcasts = collect();
            $analytics = [];
            $presented = ['kpis' => [], 'charts' => [], 'findings' => []];
            $calendar = ['kaldik' => ['month_label' => now()->translatedFormat('F Y'), 'items' => [], 'total' => 0], 'prayer' => ['available' => false, 'times' => []]];
        }

        return [
            'filters' => $filters,
            'info_slides' => $infoSlides,
            'broadcasts' => $broadcasts,
            'analytics' => $analytics,
            'kpis' => $presented['kpis'] ?? [],
            'charts' => $presented['charts'] ?? [],
            'findings' => $presented['findings'] ?? [],
            'calendar' => $calendar,
            'role_label' => $jabatanLabel,
            'profiles' => $profiles,
            'export_url' => route('user.dashboard.export', array_merge(
                ['userId' => $user->id, 'role' => $this->getRoleSlug()],
                array_filter([
                    'academic_year_id' => $filters['academic_year_id'] ?? null,
                    'semester' => $filters['semester'] ?? null,
                    'school_id' => $filters['school_id'] ?? null,
                    'grade_level_id' => $filters['grade_level_id'] ?? null,
                ]),
            )),
        ];
    }

    /**
     * Profil tampilan (KPI, grafik, temuan) untuk jabatan ini.
     * Default satu profil = slug role; controller turunan dapat membedakan
     * jabatan di dalam role yang sama (lihat DashboardProfile).
     *
     * @param  array<int, string>  $tugasTambahan
     * @return array<int, string>
     */
    protected function presentationProfiles(User $user, string $jabatanCode, array $tugasTambahan): array
    {
        return [$this->getRoleSlug()];
    }

    /**
     * Cakupan tambahan untuk analitik (mis. asrama/kamar binaan).
     *
     * @return array<string, mixed>
     */
    protected function analyticsScope(User $user): array
    {
        return [];
    }

    /**
     * Default: harus memiliki role Spatie yang sesuai.
     * Controller turunan dapat menambah akses berbasis jabatan/tugas.
     */
    protected function canAccessDashboard(User $user): bool
    {
        return $user->hasRole($this->getRoleLabel());
    }

    // =====================================================================
    // CONFIG & DETEKSI
    // =====================================================================

    protected function loadConfig(): array
    {
        $path = config_path("dashboard/{$this->getRoleSlug()}.php");

        if (! file_exists($path)) {
            Log::error("Dashboard config not found: {$path}");

            return ['jabatan' => [], 'tugas_tambahan' => [], 'default' => []];
        }

        return require $path;
    }

    /**
     * Kode jabatan struktural dari structural_positions.code.
     * Contoh: 'tenaga_kependidikan_satuan_pendidikan_kepala_fc314'.
     */
    protected function detectJabatanCode(User $user): string
    {
        $codes = $this->jabatanCodes($user);

        // Rangkap jabatan: pilih jabatan pertama yang punya konfigurasi di
        // dashboard ini (mis. guru + musyrif membuka dashboard asrama →
        // memakai konfigurasi musyrif, bukan konfigurasi kosong "guru").
        foreach ($codes as $code) {
            if (isset($this->activeConfig['jabatan'][$code])) {
                return $code;
            }
        }

        return $codes[0] ?? 'default';
    }

    /**
     * Semua kode jabatan struktural user: seluruh baris kepegawaian lalu
     * penempatan satuan kerja (jabatan utama lebih dulu).
     *
     * @return array<int, string>
     */
    protected function jabatanCodes(User $user): array
    {
        if (isset($this->jabatanCodeMemo[$user->id])) {
            return $this->jabatanCodeMemo[$user->id];
        }

        $codes = collect();

        try {
            $codes = $codes->merge(DB::table('gtk_employments')
                ->join('structural_positions', 'structural_positions.id', '=', 'gtk_employments.jabatan_id')
                ->where('gtk_employments.user_id', $user->id)
                ->orderBy('gtk_employments.created_at')
                ->pluck('structural_positions.code'));
        } catch (\Throwable $e) {
            Log::warning('jabatanCodes (employment) failed: '.$e->getMessage());
        }

        try {
            $codes = $codes->merge(DB::table('gtk_work_unit')
                ->join('structural_positions', 'structural_positions.id', '=', 'gtk_work_unit.position_id')
                ->where('gtk_work_unit.user_id', $user->id)
                ->orderByDesc('gtk_work_unit.is_primary')
                ->pluck('structural_positions.code'));
        } catch (\Throwable) {
            // Kolom position_id belum tersedia pada instalasi lama.
        }

        return $this->jabatanCodeMemo[$user->id] = $codes->filter()->unique()->values()->all();
    }

    /**
     * Daftar tugas tambahan user (gtk_additional_tasks.nama_tugas).
     * Contoh hasil: ['Wali Kelas', 'Tim Kurikulum'].
     *
     * @return array<int, string>
     */
    protected function detectTugasTambahan(User $user): array
    {
        try {
            return DB::table('gtk_additional_tasks')
                ->where('user_id', $user->id)
                ->where(function ($q) {
                    $q->whereNull('tst')->orWhereDate('tst', '>=', today());
                })
                ->orderBy('tmt')
                ->pluck('nama_tugas')
                ->merge($this->otherTeacherTaskNames($user))
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning('detectTugasTambahan failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Tugas guru dari SK (other_teacher_tasks) yang aktif; sebelumnya diabaikan
     * sehingga mis. wali kelas dari SK tugas guru tidak mendapat widgetnya.
     *
     * @return array<int, string>
     */
    protected function otherTeacherTaskNames(User $user): array
    {
        try {
            return DB::table('other_teacher_tasks')
                ->where('teacher_id', $user->id)
                ->where('is_active', 1)
                ->whereNull('deleted_at')
                ->pluck('task_name')
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Gabungkan widget dari jabatan struktural + seluruh tugas tambahan.
     *
     * @param  array<int, string>  $tugasTambahan
     * @return array<int, string>
     */
    protected function resolveWidgets(array $config, string $jabatanCode, array $tugasTambahan): array
    {
        $widgets = $config['jabatan'][$jabatanCode]['widgets']
            ?? $config['default']['widgets']
            ?? [];

        foreach ($tugasTambahan as $tugas) {
            $widgets = array_merge(
                $widgets,
                $config['tugas_tambahan'][$tugas]['widgets'] ?? []
            );
        }

        return array_values(array_unique($widgets));
    }

    /**
     * Kelompokkan widget yang sudah di-resolve ke section sesuai 'section_map' config.
     * Widget yang tidak terpetakan masuk ke section 'lainnya' (atau section pertama).
     *
     * @param  array<int, string>  $widgets
     * @return array<int, array{key:string, title:string, icon:string, widgets:array<int,string>}>
     */
    protected function groupWidgets(array $widgets, array $data, array $config): array
    {
        $definitions = $config['sections'] ?? [];
        $map = $config['section_map'] ?? [];

        if (empty($definitions)) {
            return [[
                'key' => 'semua',
                'title' => '',
                'icon' => '',
                'widgets' => $widgets,
            ]];
        }

        $groups = [];
        foreach ($definitions as $key => $meta) {
            $groups[$key] = [
                'key' => $key,
                'title' => $meta['title'] ?? ucfirst($key),
                'icon' => $meta['icon'] ?? 'ri-apps-2-line',
                'widgets' => [],
            ];
        }

        $fallback = array_key_exists('lainnya', $groups) ? 'lainnya' : array_key_first($groups);

        foreach ($widgets as $widgetKey) {
            // Widget yang tidak diimplementasikan (partial belum ada) tidak ditampilkan.
            if (($data[$widgetKey]['message'] ?? null) === 'Partial not found') {
                continue;
            }

            $sectionKey = $map[$widgetKey] ?? $fallback;

            if (! isset($groups[$sectionKey])) {
                $sectionKey = $fallback;
            }

            $groups[$sectionKey]['widgets'][] = $widgetKey;
        }

        return array_values(array_filter($groups, fn ($group) => ! empty($group['widgets'])));
    }

    // =====================================================================
    // KONTEKS SEKOLAH
    // =====================================================================

    /**
     * Resolve school id user:
     * 1. School context middleware (request attribute)
     * 2. gtk_employments.school_id
     * 3. session('school_id')
     * 4. Work unit → school (SchoolGroupService)
     */
    protected function resolveSchoolId(Request $request, User $user): ?string
    {
        try {
            if ($ctx = $request->attributes->get('schoolContextId')) {
                return (string) $ctx;
            }

            $schoolId = DB::table('gtk_employments')
                ->where('user_id', $user->id)
                ->value('school_id');

            if ($schoolId) {
                return (string) $schoolId;
            }

            // Rangkap jabatan: kepala sekolah tetap memakai sekolah yang
            // dipimpinnya walau satuan kerja utama berada di asrama.
            $principalSchoolId = School::query()
                ->where('principal_user_id', $user->id)
                ->value('id');

            if ($principalSchoolId) {
                return (string) $principalSchoolId;
            }
        } catch (\Throwable $e) {
            Log::warning('resolveSchoolId failed: '.$e->getMessage());
        }

        if ($sessionSchool = session('school_id')) {
            return (string) $sessionSchool;
        }

        try {
            return optional(SchoolGroupService::getUserSchool($user))->id;
        } catch (\Throwable $e) {
            Log::warning('resolveSchoolId (work unit) failed: '.$e->getMessage());

            return null;
        }
    }

    // =====================================================================
    // LOAD DATA WIDGET
    // =====================================================================

    /**
     * Jalankan partial tiap widget. Partial mengembalikan array data.
     * Widget yang partial-nya belum ada ditandai 'Partial not found' (di-skip oleh view).
     * Error pada satu widget tidak menghentikan widget lain.
     */
    protected function loadWidgetsData(array $widgets, User $user): array
    {
        $data = [];

        foreach ($widgets as $widgetKey) {
            $partialFile = $this->resolvePartialPath($widgetKey);

            if ($partialFile === null) {
                Log::debug("Widget partial not found: {$widgetKey} (role {$this->getRoleSlug()})");
                $data[$widgetKey] = ['error' => true, 'message' => 'Partial not found'];

                continue;
            }

            try {
                $schoolPart = $this->getUserSchoolId($user) ?? 'global';
                $jabatanPart = $this->detectJabatanCode($user);
                $cacheKey = "{$this->cachePrefix}.{$widgetKey}.user.{$user->id}.jabatan.{$jabatanPart}.scope.{$this->activeScopeKey}.school.{$schoolPart}";

                $data[$widgetKey] = $this->cacheTtl > 0
                    ? Cache::remember($cacheKey, $this->cacheTtl, fn () => $this->runPartial($partialFile, $user))
                    : $this->runPartial($partialFile, $user);
            } catch (\Throwable $e) {
                Log::error("Widget [{$widgetKey}] failed: ".$e->getMessage());
                $data[$widgetKey] = ['error' => true, 'message' => 'Data belum dapat dimuat.'];
            }
        }

        return $data;
    }

    /**
     * Cari partial widget: folder role dulu, lalu library bersama (_shared).
     */
    protected function resolvePartialPath(string $widgetKey): ?string
    {
        $roleFile = resource_path("views/dashboard/{$this->getRoleSlug()}/partials/{$widgetKey}.php");

        if (file_exists($roleFile)) {
            return $roleFile;
        }

        $sharedFile = resource_path("views/dashboard/_shared/partials/{$widgetKey}.php");

        return file_exists($sharedFile) ? $sharedFile : null;
    }

    /**
     * Partial dijalankan dalam scope $this (controller) sehingga bisa akses helper,
     * dan menerima variabel $user.
     */
    protected function runPartial(string $partialFile, User $user): array
    {
        return (function () use ($partialFile, $user) {
            $result = require $partialFile;

            return is_array($result) ? $result : [];
        })->call($this);
    }

    // =====================================================================
    // HELPERS
    // =====================================================================

    /**
     * Rombel (study group) tempat user menjadi wali kelas.
     * Urutan sumber:
     *  1. homeroom_assignments (canonical, status active + rentang tanggal)
     *  2. homeroom_teachers (is_active)
     *  3. gtk_employments.study_group_id
     *  4. study_groups.homeroom_teacher_id = users.id
     */
    protected function getHomeroomStudyGroup(User $user): ?object
    {
        try {
            $academicYearId = $this->getActiveAcademicYearId();
            $today = now()->toDateString();

            $rombel = DB::table('homeroom_assignments as ha')
                ->join('study_groups as sg', 'sg.id', '=', 'ha.study_group_id')
                ->where('ha.teacher_id', $user->id)
                ->where('ha.status', 'active')
                ->whereDate('ha.start_date', '<=', $today)
                ->where(fn ($q) => $q->whereNull('ha.end_date')->orWhereDate('ha.end_date', '>=', $today))
                ->whereNull('ha.deleted_at')
                ->when($academicYearId, fn ($q) => $q->where('ha.academic_year_id', $academicYearId))
                ->select('sg.*')
                ->first();

            if ($rombel) {
                return $rombel;
            }

            $rombel = DB::table('homeroom_teachers as ht')
                ->join('study_groups as sg', 'sg.id', '=', 'ht.study_group_id')
                ->where('ht.teacher_id', $user->id)
                ->where('ht.is_active', 1)
                ->when($academicYearId, fn ($q) => $q->where('ht.academic_year_id', $academicYearId))
                ->select('sg.*')
                ->first();

            if ($rombel) {
                return $rombel;
            }

            $gtk = DB::table('gtk_employments')->where('user_id', $user->id)->first();

            if ($gtk && ! empty($gtk->study_group_id)) {
                $rombel = DB::table('study_groups')->where('id', $gtk->study_group_id)->first();

                if ($rombel) {
                    return $rombel;
                }
            }

            return DB::table('study_groups')
                ->where('homeroom_teacher_id', $user->id)
                ->orderByDesc('is_active')
                ->first();
        } catch (\Throwable $e) {
            Log::warning('getHomeroomStudyGroup failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * School id efektif user (hasil resolusi konteks; fallback ke gtk_employments).
     */
    protected function getUserSchoolId(User $user): ?string
    {
        if ($this->resolvedSchoolId !== null) {
            return $this->resolvedSchoolId;
        }

        return DB::table('gtk_employments')
            ->where('user_id', $user->id)
            ->value('school_id');
    }

    protected function getActiveAcademicYearId(): ?string
    {
        return Cache::remember('active_academic_year_id', 3600, function () {
            return DB::table('academic_years')->where('is_active', 1)->value('id');
        });
    }
}
