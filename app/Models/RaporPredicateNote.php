<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catatan rapor berdasarkan predikat (Mumtaz Murtafi', Mumtaz, dst.)
 * untuk satu TA + semester. Dipakai saat mencetak rapor bila catatan
 * wali kelas santri masih kosong.
 *
 * Cakupan:
 *   rombel  → satu rombel (study_group_id terisi)
 *   tingkat → semua rombel di tingkat kelas (grade_level_id terisi)
 *   sekolah → semua rombel di satuan pendidikan (keduanya kosong)
 *
 * Saat mencetak, cakupan paling spesifik yang menang: rombel > tingkat > sekolah.
 */
class RaporPredicateNote extends Model
{
    public const PREDICATES = [
        "Mumtaz Murtafi'",
        'Mumtaz',
        'Jayyid Jiddan',
        'Jayyid',
        'Maqbul',
        'Roosib',
    ];

    public const SCOPES = [
        'rombel' => 'Rombel ini',
        'tingkat' => 'Tingkat kelas',
        'sekolah' => 'Semua rombel di satuan pendidikan',
    ];

    protected $table = 'rapor_predicate_notes';

    protected $fillable = [
        'school_id',
        'scope',
        'study_group_id',
        'grade_level_id',
        'academic_year_id',
        'semester',
        'predicate',
        'note',
        'note_ar',
        'updated_by',
    ];

    /**
     * Peta predikat => catatan untuk satu rombel/TA/semester, dengan urutan
     * sekolah → tingkat → rombel (cakupan spesifik menimpa yang umum).
     *
     * @return array<string, string>
     */
    public static function mapFor(
        string $studyGroupId,
        string $academicYearId,
        string $semester,
    ): array {
        return static::mapResolved($studyGroupId, $academicYearId, $semester, 'note');
    }

    /**
     * Peta predikat => catatan bahasa Arab untuk satu rombel/TA/semester.
     *
     * @return array<string, string>
     */
    public static function mapForArabic(
        string $studyGroupId,
        string $academicYearId,
        string $semester,
    ): array {
        return static::mapResolved($studyGroupId, $academicYearId, $semester, 'note_ar');
    }

    /**
     * Peta predikat => catatan untuk satu cakupan tertentu saja (dipakai
     * form pengaturan agar yang tampil adalah nilai cakupan yang dipilih).
     *
     * @return array<string, string>
     */
    public static function mapForScope(
        ?string $studyGroupId,
        ?string $gradeLevelId,
        string $academicYearId,
        string $semester,
        string $column = 'note',
    ): array {
        $query = static::query()
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->whereNotNull($column)
            ->where($column, '!=', '');

        if ($gradeLevelId) {
            $query->where('scope', 'tingkat')->where('grade_level_id', $gradeLevelId);
        } elseif ($studyGroupId) {
            $query->where('scope', 'rombel')->where('study_group_id', $studyGroupId);
        } else {
            $query->where('scope', 'sekolah')
                ->whereNull('study_group_id')
                ->whereNull('grade_level_id');
        }

        return $query->pluck($column, 'predicate')->all();
    }

    /**
     * @return array<string, string>
     */
    private static function mapResolved(
        string $studyGroupId,
        string $academicYearId,
        string $semester,
        string $column,
    ): array {
        $gradeLevelId = StudyGroup::query()->whereKey($studyGroupId)->value('grade_level_id');

        $rows = static::query()
            ->where('academic_year_id', $academicYearId)
            ->where('semester', $semester)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->where(function ($q) use ($studyGroupId, $gradeLevelId) {
                $q->where(fn ($sub) => $sub->where('scope', 'rombel')
                    ->where('study_group_id', $studyGroupId));

                if ($gradeLevelId) {
                    $q->orWhere(fn ($sub) => $sub->where('scope', 'tingkat')
                        ->where('grade_level_id', $gradeLevelId));
                }

                // Cakupan sekolah hanya baris yang benar-benar global. Tanpa
                // filter ini, baris sekolah yang masih menyimpan study_group_id
                // (mis. sisa perubahan cakupan) ikut terbaca di rombel lain.
                $q->orWhere(fn ($sub) => $sub->where('scope', 'sekolah')
                    ->whereNull('study_group_id')
                    ->whereNull('grade_level_id'));
            })
            ->get();

        // Umum dulu, spesifik terakhir agar menimpa. Urutan dalam satu
        // cakupan dibuat tetap (id naik) supaya hasilnya tidak bergantung
        // pada urutan baris yang kebetulan dikembalikan database.
        $rank = ['sekolah' => 0, 'tingkat' => 1, 'rombel' => 2];
        $map = [];

        foreach ($rows->sortBy([
            fn ($a, $b) => ($rank[$a->scope] ?? 0) <=> ($rank[$b->scope] ?? 0),
            fn ($a, $b) => (int) $a->id <=> (int) $b->id,
        ]) as $row) {
            $map[$row->predicate] = (string) $row->{$column};
        }

        return $map;
    }
}
