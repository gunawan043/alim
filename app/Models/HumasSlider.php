<?php

namespace App\Models;

use App\Services\Media\SliderImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gambar slider Beranda mobile (rasio 150:61).
 *
 * Kepemilikan mengikuti satuan kerja: slide sekolah punya school_id, slide
 * asrama punya dormitory_id, slide global (super admin/humas) tidak punya
 * keduanya sehingga tampil untuk semua wali.
 */
class HumasSlider extends Model
{
    use HasUuids;

    protected $table = 'humas_sliders';

    protected $fillable = [
        'work_unit_id', 'school_id', 'dormitory_id',
        'title', 'image_path', 'link_url', 'adapt_theme', 'status', 'sort_order',
        'starts_at', 'ends_at', 'published_at', 'created_by',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'adapt_theme' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function workUnit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function getImageUrlAttribute(): string
    {
        return asset('storage/'.$this->image_path);
    }

    /**
     * Lingkup tampil untuk label admin/API.
     */
    public function getScopeLabelAttribute(): string
    {
        if ($this->dormitory_id) {
            return 'Asrama: '.($this->dormitory?->name ?? '—');
        }

        if ($this->school_id) {
            return 'Sekolah: '.($this->school?->name ?? '—');
        }

        return 'Global (semua wali)';
    }

    public function getIsScheduledAttribute(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        $now = now();

        if ($this->starts_at && $this->starts_at->isAfter($now)) {
            return false;
        }

        if ($this->ends_at && $this->ends_at->isBefore($now)) {
            return false;
        }

        return true;
    }

    protected static function booted(): void
    {
        static::deleting(function (HumasSlider $slider) {
            app(SliderImageService::class)->delete($slider->image_path);
        });
    }
}
