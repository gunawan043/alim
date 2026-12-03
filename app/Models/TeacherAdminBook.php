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
     * Batas data "Menu Guru": buku milik guru ini ditambah buku pada konteks
     * mengajar yang sama (co-teacher), karena satu konteks mapel+rombel+TA
     * hanya punya satu buku.
     *
     * Aturan kepemilikan, berurutan:
     *  1. Konteks harus punya penugasan (SK), tidak peduli statusnya — SK
     *     semester/tahun lalu sering berstatus non-aktif, dan penugasan bisa
     *     saja sudah dihapus saat SK-nya dihapus.
     *  2. Konteks yang MASIH punya penugasan hanya boleh dibuka lewat SK
     *     aktif. Ini yang menyaring buku sisa sinkronisasi lama (mis. mapel
     *     tanpa guru yang dulu dijatuhkan ke wali kelas).
     *  3. Konteks tanpa penugasan sama sekali dianggap arsip: buku tetap
     *     terbuka bagi guru yang tercatat di bukunya.
     *
     * Dipakai bersama oleh Buku Nilai dan Jurnal agar aturannya tidak
     * bercabang antar halaman.
     */
    public function scopeForTeacherWorkspace($query, ?string $teacherId = null)
    {
        $teacherId ??= auth()->id();

        $assigned = TeachingAssignment::query()
            ->where('teacher_id', $teacherId)
            ->get(['subject_id', 'study_group_id', 'academic_year_id', 'status']);

        $sameContext = fn ($x, $c) => $x
            ->where('subject_id', $c->subject_id)
            ->where('study_group_id', $c->study_group_id)
            ->where('academic_year_id', $c->academic_year_id);

        return $query->where(function ($qq) use ($assigned, $sameContext, $teacherId) {
            foreach ($assigned as $c) {
                $qq->orWhere(fn ($x) => $sameContext($x, $c));
            }

            // Konteks tanpa penugasan sama sekali = arsip. Buku tetap terbuka
            // bagi guru yang tercatat di bukunya, supaya riwayat tidak hilang
            // saat SK-nya dihapus.
            $qq->orWhere(function ($x) use ($teacherId, $assigned, $sameContext) {
                $x->where('teacher_id', $teacherId)
                    ->whereNot(function ($n) use ($assigned, $sameContext) {
                        foreach ($assigned as $c) {
                            $n->orWhere(fn ($y) => $sameContext($y, $c));
                        }
                    });
            });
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
