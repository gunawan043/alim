<?php

namespace App\Services\Nilai;

use App\Models\TahfidzGradebook;
use App\Models\TahfidzGradebookScore;
use App\Models\TahfidzGroup;
use App\Models\TahfidzGroupMember;
use App\Models\TeacherAdminBook;
use App\Services\TahfidzLegerColumns;
use App\Services\TahfidzWeightService;

/**
 * Perakitan data tab Mapel untuk mapel tahfidz (NPT/Ziyadah/Rabt/Tikrar/STS/SAS).
 *
 * Dipakai halaman Leger (tab Mapel) dan sheet Mapel pada export Buku Nilai,
 * supaya angka di keduanya selalu sama.
 *
 * Catatan: tahfidzData() menyalin bobot departemen ke setiap buku halaqah
 * (weightService->applyToBook). Panggil SEKALI per request.
 */
class MapelDatasetService
{
    /**
     * @param  \Illuminate\Support\Collection|array  $studentIds
     * @return array{weights: array, rows: array, groups: array, members: array, book: ?string}
     */
    public function tahfidzData(
        TeacherAdminBook $book,
        $studentIds,
        ?string $academicYearId,
        ?string $semester,
    ): array {
        $studentIds = collect($studentIds)->values();

        $bookIds = TahfidzGradebook::query()
            ->where('subject_id', $book->subject_id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->where('is_active', true)
            ->pluck('id');

        $scores = TahfidzGradebookScore::query()
            ->with('gradebook:id,tahfidz_group_id,subject_id,semester,is_active')
            ->whereIn('tahfidz_gradebook_id', $bookIds)
            ->whereIn('student_id', $studentIds)
            ->get();

        // Nilai yang disimpan TANPA halaqah (per rombel) tetap harus tampil.
        // Baris ini tidak punya gradebook, jadi dicocokkan lewat rombel +
        // periode. Nilai halaqah menang bila keduanya ada.
        $rosterScores = TahfidzGradebookScore::query()
            ->whereNull('tahfidz_gradebook_id')
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $academicYearId)
            ->whereIn('student_id', $studentIds)
            ->get();

        // Nilai halaqah menang bila ada. Bila santri hanya punya nilai rombel
        // (mapel tanpa halaqah, atau halaqah belum ditarik anggotanya), nilai
        // rombel itu yang dipakai — jangan sampai nilai guru tidak tampil.
        $rows = [];

        foreach ($rosterScores as $score) {
            $rows[$score->student_id] = $score;
        }

        foreach ($scores as $score) {
            $rows[$score->student_id] = $score;
        }

        $rows = collect($rows)->map(fn ($score) => [
            'npt' => $score->npt,
            'ziyadah' => $score->ziyadah,
            'rabt' => $score->rabt,
            'tikrar' => $score->tikrar,
            'sts' => $score->sts,
            'sas' => $score->sas,
            'nr_final' => $score->nr_final,
            'nr_final_manual' => (bool) $score->nr_final_manual,
            'ket' => $score->ket,
            'group_id' => $score->gradebook?->tahfidz_group_id,
        ])->all();

        // NPT dan Tikrar punya sumber otomatis (target halaman & setoran tikrar).
        // Nilai itu hanya jadi ANGKA AWAL selama guru belum mengisi kolomnya,
        // agar guru tetap bisa mengoreksi.
        $autoColumns = app(TahfidzLegerColumns::class);
        if ($academicYearId) {
            $autoColumns->forPeriod(\App\Models\AcademicYear::find($academicYearId), (string) $semester);
        }

        foreach ($studentIds as $studentId) {
            $row = $rows[$studentId] ?? [];
            if (($row['npt'] ?? null) === null) {
                $npt = $autoColumns->npt($studentId);
                if ($npt !== null) {
                    $rows[$studentId]['npt'] = $npt;
                }
            }
            if (($row['tikrar'] ?? null) === null) {
                $groupId = $row['group_id'] ?? null;
                $tikrar = $autoColumns->tikrarAverage($studentId, $groupId);
                if ($tikrar !== null) {
                    $rows[$studentId]['tikrar'] = $tikrar;
                }
            }
        }

        // Bobot milik DEPARTEMEN, bukan buku halaqah — satu angka untuk
        // seluruh halaqah di sekolah ini pada periode yang sama.
        $weightService = app(TahfidzWeightService::class);
        $weights = $weightService->forSchool($book->school_id, $academicYearId, $semester);
        foreach (TahfidzGradebook::query()
            ->where('school_id', $book->school_id)
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->get() as $gradebook) {
            $weightService->applyToBook($gradebook);
        }

        // Halaqah tidak terikat mapel; semua halaqah pada periode ini dipakai
        // agar guru tetap bisa mengisi santri yang belum punya baris nilai.
        $groups = TahfidzGroup::query()
            ->where('academic_year_id', $academicYearId)
            ->where('is_active', true)
            ->get(['id', 'name'])
            ->all();

        $members = TahfidzGroupMember::query()
            ->whereIn('tahfidz_group_id', array_column($groups, 'id'))
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', ['aktif', 'active'])
            ->get(['tahfidz_group_id', 'student_id'])
            ->groupBy('tahfidz_group_id')
            ->map(fn ($rows) => $rows->pluck('student_id')->all())
            ->all();

        return [
            'weights' => $weights,
            'rows' => $rows,
            'groups' => $groups,
            'members' => $members,
            'book' => $scores->first()?->tahfidz_gradebook_id,
            // Buku ini punya buku halaqah? Bila tidak, tab Mapel tetap bisa
            // diisi: nilai disimpan per rombel tanpa halaqah.
            'has_gradebook' => $bookIds->isNotEmpty(),
        ];
    }
}
