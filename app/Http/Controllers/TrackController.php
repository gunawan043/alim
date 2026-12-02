<?php

namespace App\Http\Controllers;

use App\Support\TransaksiKunci;

use App\Models\GradeLevel;
use App\Models\GradeLevelSubject;
use App\Models\School;
use App\Models\StudyGroup;
use App\Models\Track;
use App\Services\SchoolUnitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pengaturan jurusan Kelas 11 & 12 pada halaman Rombongan Belajar:
 *  - daftar jurusan sekolah (master `tracks`)
 *  - jurusan tiap rombel
 *
 * Rombel berjurusan hanya menerima mapel umum + mapel bertanda jurusannya;
 * rombel tanpa jurusan menerima seluruh mapel tingkatnya.
 */
class TrackController extends Controller
{
    public function store(Request $request, string $userId)
    {
        $schoolId = $this->resolveSchool($request);

        if (! $this->hasUpperLevels($schoolId)) {
            return back()->with('error', 'Jurusan hanya berlaku untuk Kelas 11 dan 12.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:60',
            'code' => 'required|string|max:40',
        ]);

        $code = Track::normalizeCode($validated['code']);

        if ($code === '') {
            return back()->withInput()->with('error', 'Kode jurusan tidak valid. Gunakan huruf/angka, mis. TAHFIDZ.');
        }

        $duplicate = Track::query()
            ->where('school_id', $schoolId)
            ->where('code', $code)
            ->exists();

        if ($duplicate) {
            return back()->withInput()->with('error', "Kode jurusan {$code} sudah dipakai.");
        }

        Track::create([
            'school_id' => $schoolId,
            'name' => trim($validated['name']),
            'code' => $code,
            'sort_order' => (int) Track::query()->where('school_id', $schoolId)->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return back()->with('success', "Jurusan {$validated['name']} ditambahkan.");
    }

    public function update(Request $request, string $userId, string $id)
    {
        $track = $this->findTrack($request, $id);

        $validated = $request->validate([
            'name' => 'required|string|max:60',
            'is_active' => 'nullable|boolean',
        ]);

        $track->update([
            'name' => trim($validated['name']),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Jurusan {$track->name} diperbarui.");
    }

    /**
     * Hapus jurusan. Kode yang masih dipakai rombel/mapel tidak boleh
     * dihapus agar relasi data lama tidak putus — nonaktifkan saja.
     */
    public function destroy(Request $request, string $userId, string $id)
    {
        $track = $this->findTrack($request, $id);

        $dipakaiRombel = StudyGroup::query()
            ->where('school_id', $track->school_id)
            ->where('peminatan', $track->code)
            ->count();

        $dipakaiMapel = GradeLevelSubject::query()
            ->where('track', $track->code)
            ->whereIn('grade_level_id', GradeLevel::query()->where('school_id', $track->school_id)->select('id'))
            ->count();

        if ($dipakaiRombel > 0 || $dipakaiMapel > 0) {
            return back()->with(
                'error',
                "Jurusan {$track->name} masih dipakai {$dipakaiRombel} rombel dan {$dipakaiMapel} mapel. "
                .'Pindahkan rombel/mapel tersebut lebih dulu, atau nonaktifkan jurusan ini.'
            );
        }

        $track->delete();

        return back()->with('success', "Jurusan {$track->name} dihapus.");
    }

    /**
     * Tetapkan jurusan satu rombel, lalu susun ulang mapelnya.
     *
     * Rombel tanpa jurusan menerima semua mapel tingkat; rombel berjurusan
     * menerima mapel umum + mapel jurusannya saja.
     */
    public function updateRombel(Request $request, string $userId, string $id)
    {
        $studyGroup = $this->findStudyGroup($request, $id);

        abort_unless(
            $studyGroup->gradeLevel?->raporSubjectsPerStudyGroup(),
            422,
            'Jurusan hanya berlaku untuk Kelas 11 dan 12.'
        );

        $validated = $request->validate([
            'peminatan' => 'nullable|string|max:40',
        ]);

        $code = Track::normalizeCode($validated['peminatan'] ?? '');

        if ($code !== '' && ! Track::query()->where('school_id', $studyGroup->school_id)->where('code', $code)->exists()) {
            return back()->with('error', 'Jurusan tidak terdaftar. Tambahkan dulu pada Daftar Jurusan.');
        }

        $studyGroup->update(['peminatan' => $code ?: null]);

        return back()->with('success', $this->rombelMessage($studyGroup));
    }

    /**
     * Terapkan jurusan yang sama ke beberapa rombel sekaligus.
     */
    public function bulkRombel(Request $request, string $userId)
    {
        $validated = $request->validate([
            'group_ids' => 'required|array|min:1',
            'group_ids.*' => 'string',
            'peminatan' => 'nullable|string|max:40',
        ]);

        $groups = StudyGroup::query()
            ->with('gradeLevel')
            ->whereIn('id', $validated['group_ids'])
            ->get()
            ->filter(fn (StudyGroup $g) => $this->canManage($request, $g))
            ->filter(fn (StudyGroup $g) => $g->gradeLevel?->raporSubjectsPerStudyGroup());

        if ($groups->isEmpty()) {
            return back()->with('error', 'Tidak ada rombel Kelas 11/12 yang dapat diubah.');
        }

        $code = Track::normalizeCode($validated['peminatan'] ?? '');

        if ($code !== '') {
            $schoolIds = $groups->pluck('school_id')->unique();

            $terdaftar = Track::query()
                ->whereIn('school_id', $schoolIds)
                ->where('code', $code)
                ->count();

            if ($terdaftar < $schoolIds->count()) {
                return back()->with('error', 'Jurusan tidak terdaftar pada salah satu sekolah rombel terpilih.');
            }
        }

        TransaksiKunci::jalankan(function () use ($groups, $code) {
            foreach ($groups as $group) {
                $group->update(['peminatan' => $code ?: null]);
            }
        });

        return back()->with('success', "Jurusan diterapkan ke {$groups->count()} rombel.");
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function rombelMessage(StudyGroup $studyGroup): string
    {
        $label = $studyGroup->peminatanLabel();

        return $label
            ? "Rombel {$studyGroup->name} memakai jurusan {$label}: hanya menerima mapel umum dan mapel {$label}."
            : "Rombel {$studyGroup->name} tanpa jurusan: menerima seluruh mapel tingkatnya.";
    }

    private function resolveSchool(Request $request): string
    {
        $schoolId = $request->attributes->get('schoolContextId') ?: $request->input('school_id');

        abort_unless($schoolId && School::whereKey($schoolId)->exists(), 422, 'Sekolah belum dipilih.');

        if ($request->attributes->get('schoolContextId')) {
            abort_unless(
                app(SchoolUnitService::class)->canManageSchool($schoolId, $schoolId),
                403,
                'Akses ditolak.'
            );
        }

        return (string) $schoolId;
    }

    private function hasUpperLevels(string $schoolId): bool
    {
        return GradeLevel::query()
            ->where('school_id', $schoolId)
            ->whereIn('level', [11, 12])
            ->exists();
    }

    private function findTrack(Request $request, string $id): Track
    {
        $track = Track::findOrFail($id);
        $schoolId = $request->attributes->get('schoolContextId');

        if ($schoolId) {
            abort_unless(
                app(SchoolUnitService::class)->canManageSchool($schoolId, $track->school_id),
                403,
                'Akses ditolak.'
            );
        }

        return $track;
    }

    private function findStudyGroup(Request $request, string $id): StudyGroup
    {
        $studyGroup = StudyGroup::with('gradeLevel')->findOrFail($id);

        abort_unless($this->canManage($request, $studyGroup), 403, 'Akses ditolak.');

        return $studyGroup;
    }

    private function canManage(Request $request, StudyGroup $studyGroup): bool
    {
        $schoolId = $request->attributes->get('schoolContextId');

        if (! $schoolId) {
            return true;
        }

        return app(SchoolUnitService::class)->canManageSchool($schoolId, $studyGroup->school_id);
    }
}
