<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RaportRegistration extends Model
{
    protected $table = 'raport_registrations';

    protected $keyType = 'string';

    public $incrementing = false;

    public function scopeForWaliPeriod(Builder $query, array $filters): Builder
    {
        $period = validator($filters, [
            'semester' => ['sometimes', 'required', 'in:ganjil,genap'],
            'tahun_ajaran' => ['sometimes', 'required', 'string', 'regex:/^[0-9]{4}\/[0-9]{4}$/'],
            'registration_id' => ['sometimes', 'required', 'uuid'],
        ])->validate();

        return $query
            ->when(isset($period['registration_id']), fn ($q) => $q->whereKey($period['registration_id']))
            ->when(isset($period['semester']), fn ($q) => $q->where('semester', $period['semester']))
            ->when(isset($period['tahun_ajaran']), fn ($q) => $q->whereHas('academicYear',
                fn ($year) => $year->where('name', $period['tahun_ajaran'])));
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    protected $fillable = [
        'student_id',
        'study_group_id',
        'academic_year_id',
        'semester',
        'status',
        'final_score',
        'class_rank',
        'predicate',
        'homeroom_note',
        'homeroom_note_ar',
        'finalized_at',
        'printed_at',
        'finalized_by',
        'is_published',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'final_score' => 'decimal:2',
        'class_rank' => 'integer',
        'finalized_at' => 'datetime',
        'printed_at' => 'datetime',
        'is_published' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function isPublished(): bool
    {
        return (bool) $this->is_published;
    }

    /**
     * Status pipeline yang ditampilkan ke UI/API.
     */
    public function getPipelineStatusAttribute(): string
    {
        return $this->isPublished() ? 'published' : (string) $this->status;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
