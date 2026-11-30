<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Master jurusan sekolah untuk Kelas 11 & 12.
 *
 * `code` dipakai sebagai nilai `study_groups.peminatan` dan
 * `grade_level_subjects.track`, sehingga rombel berjurusan hanya menerima
 * mapel umum + mapel yang bertanda jurusannya. Rombel tanpa jurusan
 * menerima seluruh mapel tingkat.
 */
class Track extends Model
{
    protected $keyType = 'string';

    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    protected $fillable = ['school_id', 'name', 'code', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function normalizeCode(?string $code): string
    {
        return Str::lower(Str::slug(trim((string) $code), '_'));
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /**
     * Jurusan aktif satu sekolah, urut sesuai sort_order lalu nama.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function forSchool(?string $schoolId)
    {
        if (! $schoolId) {
            return collect();
        }

        return static::query()
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Peta kode → nama untuk tampilan.
     *
     * @return array<string, string>
     */
    public static function labelMap(?string $schoolId): array
    {
        return static::forSchool($schoolId)
            ->mapWithKeys(fn (self $track) => [$track->code => $track->name])
            ->all();
    }

    public function label(): string
    {
        return $this->name ?: Str::headline(str_replace('_', ' ', (string) $this->code));
    }
}
