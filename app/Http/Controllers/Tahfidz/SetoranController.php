<?php

namespace App\Http\Controllers\Tahfidz;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TahfidzSetoran;
use App\Models\TahfidzSurahMaster;
use App\Services\QuranPositionService;
use App\Services\TahfidzAccess;
use App\Services\TahfidzProgressService;
use App\Services\TahfidzSetoranTarget;
use Illuminate\Http\Request;

class SetoranController extends Controller
{
    public function __construct(
        private readonly TahfidzAccess $access,
        private readonly TahfidzProgressService $progress,
    ) {}

    public function index(Request $request, string $userId)
    {
        $groups = $this->accessibleGroups($request);
        $groupIds = $groups->pluck('id');
        $academicYears = AcademicYear::orderByDesc('start_date')->get();

        $query = TahfidzSetoran::query()
            ->whereIn('tahfidz_group_id', $groupIds)
            ->when($request->filled('group_id'), fn ($q) => $q->where('tahfidz_group_id', $request->group_id))
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->student_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('setoran_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('setoran_date', '<=', $request->date_to))
            ->when($request->filled('verification'), fn ($q) => $q->where('verification_status', $request->verification));

        $stats = [
            'total' => (clone $query)->count(),
            'pending' => (clone $query)->where('verification_status', 'pending')->count(),
            'verified' => (clone $query)->where('verification_status', 'verified')->count(),
            'today' => (clone $query)->whereDate('setoran_date', now()->toDateString())->count(),
        ];

        $setorans = $query->with(['student:id,name,nis', 'group:id,name,school_id', 'teacher:id,name', 'verifier:id,name'])
            ->orderByDesc('setoran_date')
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        $canVerify = $this->access->isSuperAdmin($request->user())
            || $this->access->isDepartment($request->user())
            || $this->access->isSchoolCoordinator($request->user(), $this->schoolId($request));

        return view('tahfidz.setoran.index', compact('userId', 'setorans', 'groups', 'academicYears', 'canVerify', 'stats'));
    }

    /**
     * Satu-satunya halaman input setoran adalah Input Hafalan Santri.
     *
     * Halaman ini sebelumnya menampilkan form kedua yang isinya sama; kini
     * hanya mengarahkan ke form tunggal itu. Santri yang halaqahnya sudah
     * diketahui langsung dibuka; bila belum, guru memilih santri di sana
     * (termasuk santri tanpa halaqah).
     */
    public function create(Request $request, string $userId)
    {
        return redirect()->route('user.tahfidz.input.index', array_filter([
            'userId' => $userId,
            'group_id' => $request->input('group_id'),
        ]));
    }

    public function store(Request $request, string $userId)
    {
        $validated = $this->validateSetoran($request);
        $academicYearId = $this->academicYearFor($validated['tahfidz_group_id'] ?? null);
        $this->authorizeSantri($request, $validated['student_id'], $academicYearId);

        // Guru pengganti boleh mencatat santri yang bukan anggota halaqahnya,
        // termasuk santri tanpa halaqah. Setoran seperti itu disimpan dengan
        // tahfidz_group_id kosong dan tetap terhitung di progres juz santri.
        $target = app(TahfidzSetoranTarget::class);
        $validated = $target->lengkapi($validated, $validated['student_id'], $academicYearId);
        $validated['week_number'] = $target->pekanSetoranBaru(
            $validated['student_id'],
            $validated['tahfidz_group_id'],
            $academicYearId,
            Student::whereKey($validated['student_id'])->value('school_id'),
            $validated['setoran_date'],
        );

        $data = $this->payload($validated, $validated['tahfidz_group_id'] ? TahfidzGroup::find($validated['tahfidz_group_id']) : null, $request, $academicYearId);
        $autoVerify = (bool) config('tahfidz.auto_verify_setoran', true);
        $data['verification_status'] = $autoVerify ? 'verified' : 'pending';

        if ($autoVerify) {
            $data['verified_by'] = $request->user()?->id;
            $data['verified_at'] = now();
            $data['verification_notes'] = 'auto-verified';
        }

        $setoran = TahfidzSetoran::create($data);

        if ($autoVerify) {
            $this->progress->recalculateForSetoran($setoran, $this->halaqahUntukProgres($validated, $academicYearId));
        }

        $message = $autoVerify
            ? 'Setoran tersimpan, terverifikasi otomatis, dan progres juz diperbarui.'
            : 'Setoran berhasil dicatat dan menunggu verifikasi manual.';

        if ($request->input('return_to') === 'input') {
            return redirect()
                ->route('user.tahfidz.input.index', ['userId' => $userId, 'student_id' => $validated['student_id']])
                ->with('success', $message);
        }

        // Disimpan dari modal inline halaman setoran-harian: kembali ke daftar
        // santri halaqah yang sama pada tanggal yang sama, tanpa pindah halaman.
        if ($request->input('return_to') === 'setoran-harian') {
            return redirect()
                ->route('user.tahfidz.setoran-bulk.index', array_filter([
                    'userId' => $userId,
                    'group_id' => $validated['tahfidz_group_id'] ?? null,
                    'date' => $validated['setoran_date'] ?? null,
                ]))
                ->with('success', $message);
        }

        return redirect()->route('user.tahfidz.setoran.index', ['userId' => $userId, 'group_id' => $validated['tahfidz_group_id']])
            ->with('success', $message);
    }

    /**
     * Ubah setoran di halaman Input Hafalan Santri, form yang sama dengan
     * pencatatan baru — bukan form kedua yang tampilannya berbeda.
     */
    public function edit(Request $request, string $userId, string $id)
    {
        $setoran = TahfidzSetoran::findOrFail($id);
        $this->authorizeSetoran($request, $setoran);
        abort_if($setoran->verification_status === 'verified', 403, 'Setoran yang sudah diverifikasi tidak dapat diedit.');

        return redirect()->route('user.tahfidz.input.index', [
            'userId' => $userId,
            'student_id' => $setoran->student_id,
            'edit' => $setoran->id,
        ]);
    }

    public function update(Request $request, string $userId, string $id)
    {
        $setoran = TahfidzSetoran::findOrFail($id);
        $this->authorizeSetoran($request, $setoran);
        abort_if($this->isLocked($setoran), 403, 'Setoran yang sudah diverifikasi manual tidak dapat diedit.');

        $validated = $this->validateSetoran($request);
        $academicYearId = $this->academicYearFor($validated['tahfidz_group_id'] ?? null);
        $this->authorizeSantri($request, $validated['student_id'], $academicYearId);

        $target = app(TahfidzSetoranTarget::class);
        $validated = $target->lengkapi($validated, $validated['student_id'], $academicYearId);

        $setoran->update($this->payload($validated, $validated['tahfidz_group_id'] ? TahfidzGroup::find($validated['tahfidz_group_id']) : null, $request, $academicYearId));

        if ($setoran->verification_status === 'verified') {
            $this->progress->recalculateForSetoran($setoran, $this->halaqahUntukProgres($validated, $academicYearId));
        }

        if ($request->input('return_to') === 'input') {
            return redirect()
                ->route('user.tahfidz.input.index', ['userId' => $userId, 'student_id' => $validated['student_id']])
                ->with('success', 'Setoran hafalan diperbarui.');
        }

        if ($request->input('return_to') === 'detail') {
            return redirect()
                ->route('user.tahfidz.santri.show', ['userId' => $userId, 'studentId' => $validated['student_id']])
                ->with('success', 'Setoran hafalan diperbarui.');
        }

        if ($request->input('return_to') === 'setoran-harian') {
            return redirect()
                ->route('user.tahfidz.setoran-bulk.index', array_filter([
                    'userId' => $userId,
                    'group_id' => $validated['tahfidz_group_id'] ?? null,
                    'date' => $validated['setoran_date'] ?? null,
                ]))
                ->with('success', 'Setoran hafalan diperbarui.');
        }

        return redirect()->route('user.tahfidz.setoran.index', ['userId' => $userId, 'group_id' => $validated['tahfidz_group_id']])
            ->with('success', 'Setoran diperbarui.');
    }

    public function verify(Request $request, string $userId, string $id)
    {
        $setoran = TahfidzSetoran::findOrFail($id);
        $group = $setoran->group;
        abort_unless($this->access->canVerifySetoran($request->user(), $group), 403, 'Anda tidak berwenang memverifikasi setoran ini.');

        $setoran->forceFill([
            'verification_status' => 'verified',
            'verified_by' => $request->user()?->id,
            'verified_at' => now(),
            'verification_notes' => $request->input('verification_notes'),
        ])->save();

        $this->progress->recalculateForSetoran($setoran);
        return back()->with('success', 'Setoran diverifikasi dan progres juz diperbarui.');
    }

    public function destroy(Request $request, string $userId, string $id)
    {
        $setoran = TahfidzSetoran::findOrFail($id);
        $this->authorizeSetoran($request, $setoran);
        abort_if($this->isLocked($setoran), 403, 'Setoran yang sudah diverifikasi manual tidak dapat dihapus.');
        $studentId = $setoran->student_id;
        $academicYearId = $setoran->academic_year_id;
        $groupId = $setoran->tahfidz_group_id;
        $setoran->delete();
        $this->progress->recalculateStudent($studentId, $academicYearId, $groupId);

        return back()->with('success', 'Setoran dihapus.');
    }

    private function accessibleGroups(Request $request)
    {
        $user = $request->user();
        $schoolId = $this->schoolId($request);
        $activeYear = AcademicYear::where('is_active', true)->first();

        $query = TahfidzGroup::query()
            ->with(['school:id,name', 'studyGroup:id,name'])
            ->where('is_active', true)
            ->when($activeYear, fn ($q) => $q->where('academic_year_id', $activeYear->id));

        if (! $this->access->canViewAllSchools($user)) {
            if ($this->access->isSchoolCoordinator($user, $schoolId)
                || $this->access->isSchoolLeader($user)) {
                $query->where('school_id', $schoolId);
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('teacher_id', $user->id)
                        ->orWhere('coordinator_id', $user->id)
                        ->orWhereHas('teachers', fn ($t) => $t->where('user_id', $user->id)->where('is_active', true)->where('can_input_setoran', true));
                });
            }
        }

        return $query->orderBy('name')->get();
    }

    private function members(TahfidzGroup $group)
    {
        return \App\Support\StudentOrder::sortStudents(
            TahfidzGroupMember::with('student:id,name,nis')
                ->where('tahfidz_group_id', $group->id)
                ->where('status', 'aktif')
                ->get()
                ->pluck('student')
                ->filter(),
            $group->school_id,
        );
    }

    private function validateSetoran(Request $request): array
    {
        return $request->validate([
            // Halaqah boleh kosong: guru pengganti mencatat santri yang belum
            // atau bukan anggotanya. Halaqah diisi otomatis bila santri punya.
            'tahfidz_group_id' => 'nullable|exists:tahfidz_groups,id',
            'student_id' => 'required|exists:students,id',
            'setoran_date' => 'required|date',
            'week_number' => 'nullable|integer|min:1|max:6',
            'setoran_type' => 'required|in:ziyadah,murajaah,tikror,robet',
            'metode_pembelajaran' => 'nullable|string|max:100',
            'juz' => 'nullable|integer|min:1|max:30',
            'surah_start_name' => 'nullable|string|max:100',
            'ayat_start' => 'nullable|integer|min:0',
            'surah_end_name' => 'nullable|string|max:100',
            'ayat_end' => 'nullable|integer|min:0',
            'halaman_start' => 'nullable|numeric|min:0|max:604',
            'baris_start' => 'nullable|integer|min:1|max:20',
            'halaman_end' => 'nullable|numeric|min:0|max:604',
            'baris_end' => 'nullable|integer|min:1|max:20',
            'jumlah_halaman' => 'nullable|numeric|min:0|max:604',
            'jumlah_baris' => 'nullable|integer|min:0|max:10000',
            'hasil_hafalan' => 'nullable|numeric|min:0|max:100',
            // Khofi & Jali = jumlah kesalahan, bukan nilai 0-100.
            'khofi' => 'nullable|integer|min:0|max:100',
            'jali' => 'nullable|integer|min:0|max:100',
            'nilai_setoran' => 'nullable|numeric|min:0|max:100',
            'capaian_target' => 'nullable|in:tercapai,belum_tercapai,melampaui',
            'keterangan_capaian' => 'nullable|string|max:2000',
            'tikrar_task' => 'nullable|string|max:3000',
            'tikrar_repetitions' => 'nullable|integer|min:0|max:1000',
            'nilai_tikrar' => 'nullable|numeric|min:0|max:100',
            'robet_status' => 'nullable|in:siap,belum_siap,perlu_diulang',
            'hasil_hafalan_catatan' => 'nullable|string|max:3000',
            'lahn_khofi_count' => 'nullable|integer|min:0|max:1000',
            'lahn_jali_count' => 'nullable|integer|min:0|max:1000',
            'nilai_lahn' => 'nullable|numeric|min:0|max:100',
            'status' => 'required|in:lulus,ulang,ditunda',
            'catatan_guru' => 'nullable|string|max:3000',
        ]);
    }

    private function payload(array $validated, ?TahfidzGroup $group, Request $request, string $academicYearId): array
    {
        $nilai = TahfidzSetoran::nilaiDariKesalahan($validated['jali'] ?? null, $validated['khofi'] ?? null);

        $position = $this->resolvePosition($validated);
        $halamanStart = $validated['halaman_start'] ?? $position['page_start'] ?? null;
        $halamanEnd = $validated['halaman_end'] ?? $position['page_end'] ?? $halamanStart;
        $barisStart = $validated['baris_start'] ?? $position['line_start'] ?? null;
        $barisEnd = $validated['baris_end'] ?? $position['line_end'] ?? $barisStart;

        $jumlahHalaman = $validated['jumlah_halaman'] ?? null;
        if ($jumlahHalaman === null && $halamanStart !== null && $halamanEnd !== null) {
            $jumlahHalaman = max(0, (float) $halamanEnd - (float) $halamanStart + 1);
        }

        return array_merge($validated, [
            'teacher_id' => $request->user()?->id,
            'academic_year_id' => $group?->academic_year_id ?? $academicYearId,
            'halaman_start' => $halamanStart,
            'baris_start' => $barisStart,
            'halaman_end' => $halamanEnd,
            'baris_end' => $barisEnd,
            'jumlah_halaman' => $jumlahHalaman,
            'nilai_setoran' => $nilai,
        ]);
    }

    private function resolvePosition(array $validated): ?array
    {
        $surahStart = $this->surahNumber($validated['surah_start_name'] ?? null);
        $surahEnd = $this->surahNumber($validated['surah_end_name'] ?? null);
        $ayatStart = $validated['ayat_start'] ?? null;

        if (! $surahStart || ! $ayatStart) {
            return null;
        }

        return app(QuranPositionService::class)->range(
            $surahStart,
            (int) $ayatStart,
            $surahEnd,
            isset($validated['ayat_end']) ? (int) $validated['ayat_end'] : null,
        );
    }

    private function surahNumber(?string $name): ?int
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        $number = TahfidzSurahMaster::query()
            ->where('name_latin', $name)
            ->value('number');

        return $number ? (int) $number : null;
    }

    private function isLocked(TahfidzSetoran $setoran): bool
    {
        return $setoran->verification_status === 'verified'
            && $setoran->verification_notes !== 'auto-verified';
    }

    private function assertMember(TahfidzGroup $group, string $studentId): void
    {
        abort_unless(
            TahfidzGroupMember::where('tahfidz_group_id', $group->id)->where('student_id', $studentId)->where('status', 'aktif')->exists(),
            422,
            'Santri bukan anggota aktif halaqah ini.'
        );
    }

    /**
     * Halaqah yang dipakai menghitung ulang progres juz.
     *
     * Setoran tanpa halaqah tetap harus memperbarui progres santri. Dipakai
     * halaqah pada setoran bila ada, lalu halaqah tempat santri menjadi
     * anggota yang terakhir menerima setorannya pada tahun ajaran ini.
     */
    private function halaqahUntukProgres(array $validated, string $academicYearId): ?string
    {
        if (! blank($validated['tahfidz_group_id'] ?? null)) {
            return (string) $validated['tahfidz_group_id'];
        }

        $groupIds = TahfidzGroupMember::query()
            ->where('student_id', $validated['student_id'])
            ->where('academic_year_id', $academicYearId)
            ->where('status', 'aktif')
            ->pluck('tahfidz_group_id');

        if ($groupIds->isEmpty()) {
            return null;
        }

        return TahfidzSetoran::query()
            ->where('student_id', $validated['student_id'])
            ->where('academic_year_id', $academicYearId)
            ->whereIn('tahfidz_group_id', $groupIds)
            ->orderByDesc('setoran_date')
            ->value('tahfidz_group_id');
    }

    /**
     * Tahun ajaran yang dipakai setoran: milik halaqah bila dipilih, jika
     * tidak memakai tahun ajaran aktif.
     */
    private function academicYearFor(?string $groupId): string
    {
        $dariHalaqah = $groupId ? TahfidzGroup::whereKey($groupId)->value('academic_year_id') : null;

        $tahun = $dariHalaqah
            ?: AcademicYear::where('is_active', true)->value('id')
            ?: AcademicYear::orderByDesc('start_date')->value('id');

        abort_unless($tahun, 422, 'Tahun ajaran belum diatur. Hubungi admin.');

        return (string) $tahun;
    }

    /**
     * Kewenangan mencatat setoran bukan anggota halaqah.
     *
     * Guru pengganti (guru Tahfidz di satuan pendidikan yang sama), koordinator,
     * dan pimpinan sekolah boleh mencatat santri mana pun di sekolahnya.
     * Selain itu hanya bila santri memang anggota halaqah yang dipilih.
     */
    private function authorizeSantri(Request $request, string $studentId, string $academicYearId): void
    {
        $user = $request->user();

        if ($this->access->isSuperAdmin($user) || $this->access->isDepartment($user)) {
            return;
        }

        if ($this->isGuruPengganti($request)) {
            abort_unless($this->santriDiSekolah($user, $studentId), 403, 'Santri tersebut bukan dari satuan pendidikan Anda.');

            return;
        }

        abort_unless(
            app(TahfidzSetoranTarget::class)->halaqahSantri($studentId, $academicYearId) !== null,
            403,
            'Anda hanya dapat mencatat setoran santri di halaqah Anda.'
        );
    }

    private function isGuruPengganti(Request $request): bool
    {
        $user = $request->user();

        return $this->access->isTahfidzTeacher($user)
            || $this->access->isSchoolCoordinator($user, $this->schoolId($request))
            || $this->access->isSchoolLeader($user);
    }

    private function santriDiSekolah($user, string $studentId): bool
    {
        $schoolUser = $this->access->schoolIdFor($user);

        return $schoolUser !== null
            && Student::whereKey($studentId)->where('school_id', $schoolUser)->exists();
    }

    private function authorizeInput(Request $request, ?TahfidzGroup $group): void
    {
        if (! $group) {
            // Setoran tanpa halaqah tidak punya halaqah untuk diperiksa;
            // kewenangannya dinilai dari sekolah guru (lihat authorizeSantri).
            return;
        }

        abort_unless($this->access->canInputSetoran($request->user(), $group), 403, 'Anda tidak berwenang mencatat setoran halaqah ini.');
    }

    /**
     * Kewenangan menyentuh setoran yang sudah ada.
     *
     * Setoran tanpa halaqah hanya boleh disentuh guru yang mencatatnya,
     * koordinator/pimpinan sekolah, atau admin — tidak oleh guru lain yang
     * kebetulan satu sekolah.
     */
    private function authorizeSetoran(Request $request, TahfidzSetoran $setoran): void
    {
        $user = $request->user();

        if ($setoran->group) {
            $this->authorizeInput($request, $setoran->group);

            return;
        }

        $boleh = $this->access->isSuperAdmin($user)
            || $this->access->isDepartment($user)
            || (string) $setoran->teacher_id === (string) $user?->id
            || ($this->access->isSchoolCoordinator($user, $this->schoolId($request))
                && $this->santriDiSekolah($user, $setoran->student_id));

        abort_unless($boleh, 403, 'Anda tidak berwenang mengubah setoran ini.');
    }

    private function schoolId(Request $request): ?string
    {
        return $request->attributes->get('schoolContextId') ?: $request->user()?->employment?->school_id;
    }
}
