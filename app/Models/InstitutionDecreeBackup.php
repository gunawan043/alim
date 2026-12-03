<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Cadangan isi satu SK pada satu waktu simpan.
 *
 * `payload` berisi bentuk yang sama dengan kiriman editor
 * (assignments, tasks, positions) sehingga dapat dikirim ulang ke
 * InstitutionDecreeMatrixService::sync() saat dipulihkan.
 */
class InstitutionDecreeBackup extends Model
{
    protected $table = 'institution_decree_backups';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'decree_id',
        'school_id',
        'academic_year_id',
        'source',
        'assignments',
        'assignment_rows',
        'tasks',
        'positions',
        'payload',
        'metadata',
        'snapshot',
        'created_by',
    ];

    protected $casts = [
        'assignments' => 'integer',
        'assignment_rows' => 'integer',
        'tasks' => 'integer',
        'positions' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    public function decree(): BelongsTo
    {
        return $this->belongsTo(InstitutionDecree::class, 'decree_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Isi cadangan dalam bentuk payload editor.
     *
     * @return array{assignments: array, tasks: array, positions: array}
     */
    public function payloadArray(): array
    {
        $payload = json_decode((string) $this->payload, true);

        return [
            'assignments' => is_array($payload['assignments'] ?? null) ? $payload['assignments'] : [],
            'tasks' => is_array($payload['tasks'] ?? null) ? $payload['tasks'] : [],
            'positions' => is_array($payload['positions'] ?? null) ? $payload['positions'] : [],
        ];
    }

    /**
     * Metadata SK (nomor, judul, tanggal, penandatangan) saat cadangan dibuat.
     */
    public function metadataArray(): array
    {
        $meta = json_decode((string) $this->metadata, true);

        return is_array($meta) ? $meta : [];
    }
}
