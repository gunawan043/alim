<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class OtherTeacherTask extends Model
{
    use SoftDeletes;
    protected $keyType = 'string';

    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    protected $fillable = [
        'teacher_id',
        'school_id',
        'academic_year_id',
        'decree_id',
        'additional_task_type_id',
        'study_group_id',
        'work_unit_id',
        'task_name',
        'task_code',
        'weekly_hours',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'weekly_hours' => 'integer',
        'is_active' => 'boolean',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function decree(): BelongsTo
    {
        return $this->belongsTo(InstitutionDecree::class, 'decree_id');
    }

    public function studyGroup(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class);
    }

    public function workUnit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class);
    }

    /**
     * Master jenis tugas tambahan. Sumber kebenaran nama tugas.
     */
    public function additionalTaskType(): BelongsTo
    {
        return $this->belongsTo(AdditionalTaskType::class, 'additional_task_type_id');
    }

    /**
     * Pasangan mapel–kelas yang didampingi (khusus Guru Pendamping).
     */
    public function pendampingSubjects(): HasMany
    {
        return $this->hasMany(OtherTeacherTaskSubject::class, 'other_teacher_task_id');
    }
}
