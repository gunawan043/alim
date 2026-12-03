<?php

namespace App\Http\Controllers\Tahfidz;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzJuzProgress;
use App\Models\TahfidzProgressRecap;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzStudentTarget;
use App\Models\TahfidzSurahMaster;
use App\Services\TahfidzAccess;
use App\Services\TahfidzPresenceService;
use App\Services\TahfidzSetoranTarget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TahfidzInputController extends Controller
{
    public function __construct(private readonly TahfidzAccess $access) {}

    public function index(Request $request, string $userId)
    {
        $this->authorizeView($request);

        $academicYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::orderByDesc('start_date')->first();
        $schoolId = $this->schoolId($request);
        $ownGroups = $this->accessibleGroups($request, $academicYear?->id);
        $schoolGroups = $this->schoolGroups($request, $academicYear?->id);
        $ownGroupIds = $ownGroups->pluck('id');
        $schoolGroupIds = $schoolGroups->pluck('id');
        $studentClassMap = TahfidzGroupMember::with('group.studyGroup')
            ->whereIn('tahfidz_group_id', $schoolGroupIds)
            ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
            ->where('status', 'aktif')
            ->get()
            ->mapWithKeys(fn ($member) => [
                $member->student_id => $member->group?->studyGroup?->name ?? $member->group?->name ?? '—',
            ]);

        // Tabel utama menampilkan santri halaqah guru. Bila halaman dibuka
        // dari sebuah halaqah tertentu (group_id), tabel dibatasi halaqah itu.
        $selectedGroupId = $request->input('group_id');
        $tabelGroupIds = $selectedGroupId && $ownGroupIds->contains($selectedGroupId)
            ? collect([$selectedGroupId])
            : $ownGroupIds;

        $members = TahfidzGroupMember::with(['student:id,name,nis,school_id', 'group:id,name,school_id'])
            ->whereIn('tahfidz_group_id', $tabelGroupIds)
            ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
            ->where('status', 'aktif')
            ->get()
            ->sortBy(fn ($member) => $member->student?->name)
            ->values();

        // Dropdown pencarian mencakup seluruh santri aktif di satuan pendidikan.
        $schoolStudents = Student::with('currentClassHistory.studyGroup')
            ->where('status', 'active')
            ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'name', 'nis', 'school_id']);

        $surahs = TahfidzSurahMaster::query()->orderBy('number')->get(['number', 'name_latin', 'name_arabic']);

        $presenceToday = app(TahfidzPresenceService::class)
            ->forStudents($schoolStudents->pluck('id'), now());

        $selected = null;
        $selectedMember = null;
        $selectedGroup = null;
        $isSubstitute = false;
        $history = collect();
        $lastSetoran = null;
        $target = null;
        $progress = collect();
        $recap = null;
        $canInput = false;
        $editSetoran = null;
        $pekanOtomatis = null;

        if ($request->filled('student_id')) {
            $selected = Student::find($request->input('student_id'));
            if (! $selected) {
                return redirect()
                    ->route('user.tahfidz.input.index', ['userId' => $userId])
                    ->with('error', 'Santri tidak ditemukan.');
            }

            $selectedMember = TahfidzGroupMember::with('group.school')
                ->whereIn('tahfidz_group_id', $schoolGroupIds)
                ->where('student_id', $selected->id)
                ->where('status', 'aktif')
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->first();

            // Guru pengganti: santri boleh berasal dari halaqah lain, dan
            // santri yang belum punya halaqah pun tetap bisa diinput. Setoran
            // seperti itu tersimpan dengan halaqah kosong.
            $isSubstitute = $selectedMember === null
                || ! $ownGroupIds->contains($selectedMember->tahfidz_group_id);

            if ($selectedMember && ! $this->access->canViewGroup($request->user(), $selectedMember->group)
                && ! $this->bolehGuruPengganti($request, $selected)) {
                return redirect()
                    ->route('user.tahfidz.input.index', ['userId' => $userId])
                    ->with('error', 'Santri belum terdaftar dalam halaqah pada satuan pendidikan ini.');
            }

            $selectedGroup = $selectedMember?->group;
            $canInput = $selectedGroup
                ? $this->access->canInputSetoran($request->user(), $selectedGroup)
                : $this->bolehGuruPengganti($request, $selected);

            $history = TahfidzSetoran::with(['teacher:id,name', 'verifier:id,name'])
                ->where('student_id', $selected->id)
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->orderByDesc('setoran_date')
                ->orderByDesc('created_at')
                ->limit(30)
                ->get();
            $lastSetoran = $history->first();
            $target = TahfidzStudentTarget::where('student_id', $selected->id)
                ->when($selectedGroup, fn ($query) => $query->where('tahfidz_group_id', $selectedGroup->id))
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->orderByDesc('target_bulan')
                ->first();
            $progress = TahfidzJuzProgress::where('student_id', $selected->id)
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->orderBy('juz_number')
                ->get();
            $recap = TahfidzProgressRecap::where('student_id', $selected->id)
                ->when($academicYear, fn ($query) => $query->where('academic_year_id', $academicYear->id))
                ->orderByDesc('semester')
                ->first();

            // Mode ubah: setoran yang belum terkunci dibuka di form yang sama,
            // bukan di halaman form terpisah.
            if ($request->filled('edit') && $canInput) {
                $ubah = TahfidzSetoran::where('student_id', $selected->id)
                    ->whereKey($request->input('edit'))
                    ->first();

                // Hanya setoran yang boleh diubah (bukan hasil verifikasi manual).
                if ($ubah && ($ubah->verification_status !== 'verified' || $ubah->verification_notes === 'auto-verified')) {
                    $editSetoran = $ubah;
                }
            }

            // Pekan yang diusulkan untuk setoran baru: mengikuti pekan efektif
            // sekolah, tanpa melompat melewati pekan yang terlewat.
            if ($academicYear && $canInput) {
                $pekanOtomatis = app(TahfidzSetoranTarget::class)->pekanSetoranBaru(
                    $selected->id,
                    $selectedGroup?->id,
                    $academicYear->id,
                    $selected->school_id ?? $schoolId,
                    now(),
                );
            }
        }

        return view('tahfidz.input.index', compact(
            'userId', 'academicYear', 'ownGroups', 'schoolGroups', 'members', 'schoolStudents', 'studentClassMap', 'surahs',
            'selected', 'selectedMember', 'selectedGroup', 'isSubstitute', 'history',
            'lastSetoran', 'target', 'progress', 'recap', 'canInput', 'presenceToday', 'editSetoran', 'pekanOtomatis'
        ));
    }

    /**
     * Pekan setoran untuk tanggal tertentu (dipakai form saat tanggal diubah).
     */
    public function pekan(Request $request, string $userId): JsonResponse
    {
        $this->authorizeView($request);

        $academicYear = AcademicYear::where('is_active', true)->first()
            ?? AcademicYear::orderByDesc('start_date')->first();
        $student = $request->filled('student_id') ? Student::find($request->input('student_id')) : null;

        if (! $academicYear) {
            return response()->json(['pekan' => null]);
        }

        $pekan = app(TahfidzSetoranTarget::class)->pekanSetoranBaru(
            $student?->id ?? '',
            null,
            $academicYear->id,
            $request->attributes->get('schoolContextId') ?: $student?->school_id ?: $this->schoolId($request),
            $request->input('tanggal'),
        );

        return response()->json(['pekan' => $pekan]);
    }

    private function schoolGroups(Request $request, ?string $academicYearId)
    {
        $user = $request->user();
        $schoolId = $this->schoolId($request);

        return TahfidzGroup::query()
            ->with(['school:id,name', 'studyGroup:id,name'])
            ->where('is_active', true)
            ->when($academicYearId, fn ($query) => $query->where('academic_year_id', $academicYearId))
            ->when($schoolId, fn ($query) => $query->where('school_id', $schoolId))
            ->when(! $this->access->canViewAllSchools($user) && ! $schoolId, fn ($query) => $query->whereIn('id', $this->accessibleGroups($request, $academicYearId)->pluck('id')))
            ->orderBy('name')
            ->get();
    }

    private function accessibleGroups(Request $request, ?string $academicYearId)
    {
        $user = $request->user();
        $schoolId = $this->schoolId($request);

        $query = TahfidzGroup::query()
            ->with('school:id,name')
            ->where('is_active', true)
            ->when($academicYearId, fn ($query) => $query->where('academic_year_id', $academicYearId));

        if (! $this->access->canViewAllSchools($user)) {
            if ($this->access->isSchoolCoordinator($user, $schoolId)
                || $this->access->isSchoolLeader($user)) {
                $query->where('school_id', $schoolId);
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('teacher_id', $user->id)
                        ->orWhere('coordinator_id', $user->id)
                        ->orWhereHas('teachers', fn ($teacher) => $teacher->where('user_id', $user->id)->where('is_active', true));
                });
            }
        }

        return $query->orderBy('name')->get();
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(
            $this->access->canViewAllSchools($request->user())
            || $this->access->isSchoolCoordinator($request->user(), $this->schoolId($request))
            || $this->access->isSchoolLeader($request->user())
            || $this->access->isTahfidzTeacher($request->user())
            || (function_exists('canPermission') && canPermission('tahfidz_view')),
            403,
            'Anda tidak berwenang menginput hafalan tahfidz.'
        );
    }

    /**
     * Apakah guru ini boleh mencatat setoran santri di luar halaqahnya.
     *
     * Aturannya mengikuti kewenangan guru pengganti yang sudah dipakai pada
     * setoran per halaqah: guru Tahfidz, koordinator, dan pimpinan sekolah —
     * semuanya dibatasi pada santri dari satuan pendidikan yang sama.
     */
    private function bolehGuruPengganti(Request $request, Student $student): bool
    {
        $user = $request->user();

        if ($this->access->canViewAllSchools($user)) {
            return true;
        }

        $bolehPeran = $this->access->isTahfidzTeacher($user)
            || $this->access->isSchoolCoordinator($user, $this->schoolId($request))
            || $this->access->isSchoolLeader($user);

        if (! $bolehPeran) {
            return false;
        }

        $sekolahGuru = $this->access->schoolIdFor($user);

        return $sekolahGuru !== null && (string) $student->school_id === (string) $sekolahGuru;
    }

    /**
     * Satuan pendidikan tempat guru bertugas.
     *
     * gtk_employments.school_id kosong pada data produksi, jadi fallback ke
     * kolom itu membuat cakupan sekolah hilang (dropdown santri menjadi
     * seluruh pondok). Penempatan diselesaikan lewat TahfidzAccess supaya
     * sama dengan aturan input setoran.
     */
    private function schoolId(Request $request): ?string
    {
        $user = $request->user();

        return $request->attributes->get('schoolContextId')
            ?: ($user ? $this->access->schoolIdFor($user) : null);
    }
}
