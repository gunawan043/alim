<?php

namespace App\Http\Controllers\Kurikulum;

use App\Http\Controllers\Concerns\AssertsPeriodLock;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CapaianPembelajaran;
use App\Models\GradeLevel;
use App\Models\KurikulumEditGrant;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TujuanPembelajaran;
use App\Services\CurriculumProfileFilterService;
use App\Services\CurriculumProfileService;
use App\Services\KurikulumAccess;
use Illuminate\Http\Request;

/**
 * CP — Capaian Pembelajaran (per mapel + fase + tahun ajaran).
 * Dikelola tim kurikulum dan guru pengampu mapel; menjadi dasar penyusunan TP.
 */
class CapaianPembelajaranController extends Controller
{
    use AssertsPeriodLock;

    public function __construct(private readonly KurikulumAccess $access) {}

    public function index(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        // ARSIP PERIODE: CP kini ber-versi tahun ajaran (baris lama NULL = fallback).
        $academicYears = AcademicYear::orderByDesc('start_date')->orderByDesc('name')->get();
        $activeAyId = $academicYears->firstWhere('is_active', true)?->id;
        $academicYearId = $request->input('academic_year_id', $activeAyId);
        $selectedAy = $academicYears->firstWhere('id', $academicYearId);
        $isArchiveAy = $academicYearId && $activeAyId && (string) $academicYearId !== (string) $activeAyId;

        $profileService = app(CurriculumProfileService::class);
        $curriculumProfile = $profileService->resolve($schoolId, $academicYearId);
        $profileScope = app(CurriculumProfileFilterService::class)->scope($request);

        // Menu Guru: hanya mapel yang diampu (plus serumpun untuk dibaca).
        // Menu jabatan mengirim lingkup=semua untuk melihat seluruh mapel.
        $broad = $this->access->isBroadScope($request->user(), $request);

        $filterSubjectIds = $broad
            ? null
            : $this->access->personalSubjectIds($request->user(), $schoolId, $academicYearId);

        $query = CapaianPembelajaran::query()
            ->with(['subject:id,name,code', 'creator:id,name', 'curriculumProfile:id,code,name,authority'])
            ->forSchool($schoolId)
            ->forAcademicYear($academicYearId)
            ->orderByAcademicYearFirst()
            ->when(! $broad, function ($q) use ($request, $schoolId) {
                // Guru: hanya CP mapel yang diampu / serumpun.
                $viewable = $this->access->personalSubjectIds($request->user(), $schoolId);
                $q->whereIn('subject_id', $viewable ?: ['-']);
            })
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->subject_id))
            ->when($request->filled('fase'), fn ($q) => $q->where('fase', $request->fase))
            ->orderBy('fase')
            ->orderBy('urutan')
            ->orderBy('created_at');

        app(CurriculumProfileFilterService::class)->apply($query, $curriculumProfile?->id, $profileScope);

        // Baris versi TA menutupi baris lama (NULL) dengan kunci logis yang sama.
        $cpList = $query->get()
            ->unique(fn ($cp) => $cp->subject_id.'|'.$cp->fase.'|'.($cp->elemen ?? ''))
            ->values();

        $subjects = Subject::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->where('is_active', true)
            ->when($filterSubjectIds !== null, fn ($q) => $q->whereIn('id', $filterSubjectIds ?: ['-']))
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        // Opsi fase diambil dari data jenjang (tidak di-hardcode).
        $faseOptions = GradeLevel::query()
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->whereNotNull('fase')
            ->where('fase', '!=', '')
            ->distinct()
            ->orderBy('fase')
            ->pluck('fase');

        $tpCounts = TujuanPembelajaran::query()
            ->active()
            ->bySchool($schoolId)
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->subject_id))
            ->get(['capaian_pembelajaran_id'])
            ->groupBy('capaian_pembelajaran_id')
            ->map->count();

        // Editor kurikulum boleh semua mapel; guru hanya mapel yang diampu
        // (atau diberi izin edit) pada tahun ajaran terpilih.
        $isKurikulumEditor = $this->access->isKurikulumEditor($request->user());
        $taughtSubjectIds = $this->manageableSubjectIds($request->user()->id, $academicYearId, $schoolId);

        $formSubjects = $isKurikulumEditor
            ? $subjects
            : $subjects->whereIn('id', $taughtSubjectIds ?: ['-'])->values();
        $managedSubjectIds = $isKurikulumEditor
            ? $subjects->pluck('id')->all()
            : $taughtSubjectIds;

        $cpUpdateUrlTemplate = route('user.kurikulum.cp.update', ['userId' => $userId, 'id' => '__ID__']);

        return view('kurikulum.cp.index', compact(
            'userId',
            'schoolId',
            'cpList',
            'subjects',
            'formSubjects',
            'managedSubjectIds',
            'faseOptions',
            'tpCounts',
            'cpUpdateUrlTemplate',
            'academicYears',
            'academicYearId',
            'selectedAy',
            'isArchiveAy',
            'isKurikulumEditor',
            'curriculumProfile',
            'profileScope'
        ));
    }

    public function store(Request $request, string $userId)
    {
        $schoolId = $request->attributes->get('schoolContextId');

        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'fase' => 'required|string|max:5',
            'elemen' => 'nullable|string|max:100',
            'deskripsi' => 'required|string|max:5000',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        // ARSIP PERIODE: CP baru menjadi versi TA terpilih (default TA aktif).
        $validated['academic_year_id'] = $validated['academic_year_id']
            ?? AcademicYear::where('is_active', true)->value('id');

        $this->authorizeManage($request, $validated['subject_id'], $validated['academic_year_id'], $schoolId);

        $this->assertPeriodNotLocked($validated['academic_year_id'], 'Capaian Pembelajaran');

        $validated['school_id'] = $schoolId;
        $validated['created_by'] = $request->user()->id;
        $validated['is_active'] = $request->boolean('is_active', true);

        CapaianPembelajaran::create($validated);

        return redirect()
            ->route('user.kurikulum.cp.index', ['userId' => $userId, 'subject_id' => $validated['subject_id'], 'academic_year_id' => $validated['academic_year_id']])
            ->with('success', 'Capaian Pembelajaran berhasil ditambahkan.');
    }

    public function update(Request $request, string $userId, string $id)
    {
        $cp = CapaianPembelajaran::findOrFail($id);
        $schoolId = $request->attributes->get('schoolContextId');
        $this->authorizeManage($request, $cp->subject_id, $cp->academic_year_id, $cp->school_id);
        $validated = $request->validate([
            'subject_id' => 'required|exists:subjects,id',
            'academic_year_id' => 'nullable|exists:academic_years,id',
            'fase' => 'required|string|max:5',
            'elemen' => 'nullable|string|max:100',
            'deskripsi' => 'required|string|max:5000',
            'urutan' => 'nullable|integer|min:0',
            'is_active' => 'boolean',
        ]);

        $targetAyId = $validated['academic_year_id'] ?? $cp->academic_year_id;
        $this->authorizeManage($request, $validated['subject_id'], $targetAyId, $schoolId);

        $this->assertPeriodNotLocked($cp->academic_year_id, 'Capaian Pembelajaran');
        $this->assertPeriodNotLocked($validated['academic_year_id'] ?? null, 'Capaian Pembelajaran');

        $validated['is_active'] = $request->boolean('is_active', true);
        $cp->update($validated);

        return redirect()
            ->route('user.kurikulum.cp.index', ['userId' => $userId, 'subject_id' => $cp->subject_id])
            ->with('success', 'Capaian Pembelajaran berhasil diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $cp = CapaianPembelajaran::findOrFail($id);
        $this->authorizeManage($request, $cp->subject_id, $cp->academic_year_id, $cp->school_id);

        $this->assertPeriodNotLocked($cp->academic_year_id, 'Capaian Pembelajaran');

        $cp->delete();

        return redirect()
            ->route('user.kurikulum.cp.index', ['userId' => $userId])
            ->with('success', 'Capaian Pembelajaran berhasil dihapus.');
    }

    /**
     * ID mapel yang boleh dikelola pengguna untuk TP/CP pada TA ini:
     * mapel yang diampu (SK mengajar aktif) + yang diberi izin edit.
     *
     * @return array<int, string>
     */
    private function manageableSubjectIds(string $userId, ?string $academicYearId, ?string $schoolId): array
    {
        $taught = TeachingAssignment::query()
            ->where('teacher_id', $userId)
            ->where('status', 'active')
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->pluck('subject_id')
            ->all();

        $granted = KurikulumEditGrant::query()
            ->where('requested_by', $userId)
            ->where('status', KurikulumEditGrant::STATUS_APPROVED)
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))
            ->pluck('subject_id')
            ->all();

        return array_values(array_unique(array_merge($taught, $granted)));
    }

    /**
     * Boleh mengelola CP mapel ini? Editor kurikulum (semua mapel), atau
     * guru pengampu mapel tersebut pada TA terkait (bukan pengawas).
     */
    private function authorizeManage(Request $request, string $subjectId, ?string $academicYearId, ?string $schoolId): void
    {
        $schoolId = $schoolId ?? $request->attributes->get('schoolContextId');

        if (! $this->access->isKurikulumEditor($request->user())) {
            $managed = $this->manageableSubjectIds($request->user()->id, $academicYearId, $schoolId);
            if (! in_array((string) $subjectId, array_map('strval', $managed), true)) {
                abort(403, 'Anda tidak berwenang mengelola CP untuk mata pelajaran ini.');
            }
        }

        if ($schoolId && $request->attributes->get('schoolContextId') && $schoolId !== $request->attributes->get('schoolContextId')) {
            abort(403, 'Akses ditolak.');
        }
    }
}
