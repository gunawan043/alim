<?php

namespace App\Models;

use App\Services\TahfidzGradebookCalculator;
use App\Services\TahfidzWeightService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Buku nilai tahfidz untuk satu halaqah pada satu mapel dan satu periode.
 *
 * Berbeda dari `teacher_admin_books` yang diikat ke rombel: buku ini
 * mengikuti halaqah, karena anggota halaqah bisa berasal dari beberapa
 * rombel dalam satu tingkat.
 */
class TahfidzGradebook extends Model
{
    protected $table = 'tahfidz_gradebooks';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function boot(): void
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    protected $fillable = [
        'tahfidz_group_id', 'subject_id', 'academic_year_id', 'school_id', 'semester',
        'weight_npt', 'weight_ziyadah', 'weight_rabt', 'weight_tikrar', 'weight_sts', 'weight_sas', 'is_active',
        'sts_material', 'sts_surah_start', 'sts_ayah_start', 'sts_surah_end', 'sts_ayah_end',
        'sts_juz', 'sts_page_start', 'sts_line_start', 'sts_page_end', 'sts_line_end',
        'sas_material', 'sas_surah_start', 'sas_ayah_start', 'sas_surah_end', 'sas_ayah_end',
        'sas_juz', 'sas_page_start', 'sas_line_start', 'sas_page_end', 'sas_line_end',
    ];

    protected $casts = [
        'weight_npt' => 'float',
        'weight_ziyadah' => 'float',
        'weight_rabt' => 'float',
        'weight_tikrar' => 'float',
        'weight_sts' => 'float',
        'weight_sas' => 'float',
        'is_active' => 'boolean',
        'sts_ayah_start' => 'integer',
        'sts_ayah_end' => 'integer',
        'sts_juz' => 'integer',
        'sts_page_start' => 'integer',
        'sts_line_start' => 'integer',
        'sts_page_end' => 'integer',
        'sts_line_end' => 'integer',
        'sas_ayah_start' => 'integer',
        'sas_ayah_end' => 'integer',
        'sas_juz' => 'integer',
        'sas_page_start' => 'integer',
        'sas_line_start' => 'integer',
        'sas_page_end' => 'integer',
        'sas_line_end' => 'integer',
    ];

    /**
     * Materi ujian satu jenis (sts/sas) dalam bentuk siap tampil.
     *
     * @return array<string, mixed>|null
     */
    public function examMaterial(string $jenis): ?array
    {
        $jenis = in_array($jenis, ['sts', 'sas'], true) ? $jenis : 'sts';

        $surahStart = $this->{$jenis.'_surah_start'};
        if (blank($surahStart) && blank($this->{$jenis.'_material'})) {
            return null;
        }

        return [
            'label' => $this->{$jenis.'_material'},
            'surah_start' => $surahStart,
            'surah_end' => $this->{$jenis.'_surah_end'},
            'ayah_start' => $this->{$jenis.'_ayah_start'},
            'ayah_end' => $this->{$jenis.'_ayah_end'},
            'juz' => $this->{$jenis.'_juz'},
            'page_start' => $this->{$jenis.'_page_start'},
            'line_start' => $this->{$jenis.'_line_start'},
            'page_end' => $this->{$jenis.'_page_end'},
            'line_end' => $this->{$jenis.'_line_end'},
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(TahfidzGroup::class, 'tahfidz_group_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(TahfidzGradebookScore::class, 'tahfidz_gradebook_id');
    }

    /** @return array{npt: float, ziyadah: float, rabt: float, tikrar: float, sts: float, sas: float} */
    public function weights(): array
    {        $weights = [
            'npt' => (float) $this->weight_npt,
            'ziyadah' => (float) $this->weight_ziyadah,
            'rabt' => (float) $this->weight_rabt,
            'tikrar' => (float) $this->weight_tikrar,
            'sts' => (float) $this->weight_sts,
            'sas' => (float) $this->weight_sas,
        ];

        // Bobot 0 pada semua kolom bukan pilihan yang sah — itu tanda data
        // belum termuat. Jatuh ke bobot departemen agar nilai tidak hilang
        // diam-diam.
        if (array_sum($weights) <= 0) {
            return app(TahfidzWeightService::class)->forSchool(
                $this->school_id,
                $this->academic_year_id,
                $this->semester,
            );
        }

        return $weights;
    }

    public function totalWeight(): float
    {
        return array_sum($this->weights());
    }

    /**
     * KKM mapel tahfidz untuk buku ini (dari `subject_kktp`).
     *
     * Dicari dari yang paling spesifik ke paling umum: semester + tingkat
     * kelas, lalu tingkat kelas, lalu semester, lalu sekolah+mapel. Lebih
     * baik memakai angka yang ada daripada membiarkan status kosong.
     */
    public function kkmScore(): ?float
    {
        $gradeLevelId = $this->relationLoaded('group')
            ? $this->group?->grade_level_id
            : $this->group()->value('grade_level_id');

        $base = \App\Models\SubjectKktp::query()
            ->where('subject_id', $this->subject_id)
            ->where('school_id', $this->school_id)
            ->where('academic_year_id', $this->academic_year_id);

        $candidates = [
            (clone $base)->where('semester', $this->semester)->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId)),
            (clone $base)->when($gradeLevelId, fn ($q) => $q->where('grade_level_id', $gradeLevelId)),
            (clone $base)->where('semester', $this->semester),
            (clone $base),
        ];

        foreach ($candidates as $query) {
            $kkm = $query->orderByDesc('updated_at')->value('kkm_score');

            if ($kkm !== null) {
                return round((float) $kkm, 2);
            }
        }

        return null;
    }

    /**
     * Hitung ulang NR Final + nilai rapor STS/SAS seluruh baris nilai.
     * Dipakai setelah bobot diubah agar angka lama tidak tertinggal.
     */
    public function recalcAll(): int
    {
        $calculator = app(TahfidzGradebookCalculator::class);
        $weights = $this->weights();
        $kkm = $this->kkmScore();
        $updated = 0;

        foreach ($this->scores()->get() as $score) {
            $values = [
                'npt' => $score->npt,
                'ziyadah' => $score->ziyadah,
                'rabt' => $score->rabt,
                'tikrar' => $score->tikrar,
                'sts' => $score->sts,
                'sas' => $score->sas,
            ];

            // Koreksi manual NR Final harus bertahan walau bobot departemen
            // berubah; hanya komponen yang dihitung ulang.
            $manualNrFinal = $score->nr_final_manual ? $score->nr_final : null;

            $calculator->apply($score, $this);
            $score->rapor_sts = $calculator->raporSts($values, $weights);
            $score->rapor_sas = $calculator->raporSas($values, $weights);
            $score->kkm = $kkm;
            $score->status_lulus = $calculator->statusFor($score->rapor_sts, $kkm);

            if ($manualNrFinal !== null) {
                $score->nr_final = (float) $manualNrFinal;
                $score->rapor_sas = (float) $manualNrFinal;
            }

            if ($score->isDirty()) {
                $score->save();
            }
            $updated++;
        }

        return $updated;
    }

    /**
     * Nilai tahfidz per rombel (tanpa buku halaqah), diindeks per student_id.
     *
     * Dipakai buku mapel bertanda tahfidz pada rombel yang belum memiliki
     * halaqah: nilainya tetap satu tabel, hanya tanpa buku halaqah.
     *
     * @return \Illuminate\Support\Collection<string, TahfidzGradebookScore>
     */
    public static function rosterScores(TeacherAdminBook $book): \Illuminate\Support\Collection
    {
        return TahfidzGradebookScore::query()
            ->whereNull('tahfidz_gradebook_id')
            ->where('study_group_id', $book->study_group_id)
            ->where('academic_year_id', $book->academic_year_id)
            ->get()
            ->keyBy('student_id');
    }
}
