<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class TeacherAdminBook extends Model
{
    protected $table = 'teacher_admin_books';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            $m->id = $m->id ?: (string) Str::uuid();
            $m->context_key ??= self::contextKeyFor(
                $m->subject_id,
                $m->study_group_id,
                $m->academic_year_id,
                $m->semester,
            );
        });
        static::updating(function ($m) {
            // Konteks buku tidak boleh berubah tanpa memperbarui kuncinya;
            // bila berubah, kunci ikut dihitung ulang agar pencarian konteks
            // berikutnya tidak membuat buku kedua.
            if ($m->isDirty(['subject_id', 'study_group_id', 'academic_year_id', 'semester'])) {
                $m->context_key = self::contextKeyFor(
                    $m->subject_id,
                    $m->study_group_id,
                    $m->academic_year_id,
                    $m->semester,
                );
            }
        });
    }

    /**
     * Kunci satu konteks buku nilai: mapel + rombel + tahun ajaran + semester.
     *
     * Satu konteks = satu buku. Pergantian guru di SK memindahkan kepemilikan
     * buku yang sudah ada, bukan membuat buku baru.
     */
    public static function contextKeyFor(?string $subjectId, ?string $studyGroupId, ?string $academicYearId, ?string $semester): ?string
    {
        if (! $subjectId || ! $studyGroupId || ! $academicYearId || ! $semester) {
            return null;
        }

        return $subjectId.'|'.$studyGroupId.'|'.$academicYearId.'|'.$semester;
    }

    protected $fillable = [
        'id',
        'teacher_id',
        'subject_id',
        'study_group_id',
        'school_id',
        'academic_year_id',
        'decree_id',
        'semester',
        'context_key',
        'teaching_id',
        'kktp_id',
        'is_active',
        'locked_at',
        'locked_by',
        'published_at',
        'published_by',
        'auto_publish',
        'guardian_visible_columns',
        'nr_final_weight_rs',
        'nr_final_weight_sts',
        'nr_final_weight_sas',
        'sumatif_columns',
        'sts_columns',
        'sas_columns',
        'formatif_columns',
    ];

    protected $casts = [
        'nr_final_weight_rs' => 'float',
        'nr_final_weight_sts' => 'float',
        'nr_final_weight_sas' => 'float',
        'sumatif_columns' => 'array',
        'sts_columns' => 'array',
        'sas_columns' => 'array',
        'formatif_columns' => 'array',
        'locked_at' => 'datetime',
        'published_at' => 'datetime',
        'auto_publish' => 'boolean',
        'guardian_visible_columns' => 'array',
    ];

    /**
     * Nilai final buku terkunci — perubahan hanya setelah dibuka kurikulum.
     */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * Kolom nilai yang boleh dilihat wali/API.
     * Null berarti semua kolom (kompatibel dengan data lama).
     *
     * @return array<int, string>|null
     */
    public function guardianVisibleColumns(): ?array
    {
        return is_array($this->guardian_visible_columns) ? $this->guardian_visible_columns : null;
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    /**
     * SK pembagian tugas yang menerbitkan buku nilai ini.
     */
    public function decree(): BelongsTo
    {
        return $this->belongsTo(InstitutionDecree::class, 'decree_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    /**
     * Buku milik guru untuk workspace pribadi (Buku Nilai).
     *
     * Dua sumber digabung, bukan dipilih salah satu:
     *  1. buku yang tercatat atas nama guru (`teacher_id`), dan
     *  2. buku pada konteks SK mengajar yang masih aktif.
     *
     * Buku milik guru SELALU tampil walau SK-nya berubah atau dicabut. Nilai
     * yang sudah diisi tidak boleh tampak hilang hanya karena administrasi SK
     * berganti — perubahan SK memindahkan kepemilikan buku, tidak menghapusnya.
     * Konteks SK aktif hanya MENAMBAH buku lain yang kini menjadi tanggung
     * jawab guru ini, bukan menggantikan buku yang sudah ia miliki.
     */
    public function scopeForTeacherWorkspace($query, ?string $teacherId = null)
    {
        $teacherId ??= auth()->id();

        $assigned = TeachingAssignment::query()
            ->where('teacher_id', $teacherId)
            ->where('status', 'active')
            ->get(['subject_id', 'study_group_id', 'academic_year_id']);

        return $query->where(function ($qq) use ($teacherId, $assigned) {
            $qq->where('teacher_id', $teacherId);

            foreach ($assigned as $c) {
                $qq->orWhere(fn ($x) => $x
                    ->where('subject_id', $c->subject_id)
                    ->where('study_group_id', $c->study_group_id)
                    ->where('academic_year_id', $c->academic_year_id));
            }
        });
    }

    public function nilaiSumatifs(): HasMany
    {
        return $this->hasMany(NilaiSumatif::class, 'admin_book_id');
    }

    public function nilaiFormatif(): HasMany
    {
        return $this->hasMany(NilaiFormatif::class, 'admin_book_id');
    }

    public function penghargaanAkademik(): HasMany
    {
        return $this->hasMany(PenghargaanAkademik::class, 'admin_book_id');
    }

    public function pembiasaanPagi(): HasMany
    {
        return $this->hasMany(PembiasaanPagi::class, 'admin_book_id');
    }

    public function kktp(): BelongsTo
    {
        return $this->belongsTo(SubjectKktp::class, 'kktp_id');
    }
}
