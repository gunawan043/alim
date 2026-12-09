<?php

namespace App\Models;

use App\Services\Documents\SchoolLeaderService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class School extends Model
{
    use HasFactory;

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::creating(fn ($m) => $m->id = $m->id ?: (string) Str::uuid());
    }

    protected $fillable = [
        'work_unit_id',
        'school_code',
        'npsn',
        'nss',
        'name',
        'address',
        'province_code',
        'city_code',
        'district_code',
        'village_code',
        'postal_code',
        'phone',
        'email',
        'website',
        'school_level',
        'school_status',
        'boarding_type',
        'accreditation',
        'accreditation_year',
        'principal_name',
        'principal_name_ar',        'principal_nip',
        'principal_nupy',
        'principal_user_id',
        'operational_hours',
        'established_date',
        'established_decree',
        'land_area',
        'building_area',
        'is_active',
        'nilai_rounding',
        'nilai_turunan_locked',
        'min_effective_days_per_week',
        'logo_path',
        'kop_path',
        'ttd_ksp_path',
        'stamp_path',
        'document_visual_settings',
        'kop_nama',
        'kop_alamat',
        'kop_telp',
        'kop_email',
        'kop_website',
        'kop_npsn',
        'kopsis_active',
        'bank_name',
        'bank_cabang',
        'bank_rekening',
        'bank_an',
        'npwp',
    ];

    /**
     * Satuan pendidikan mendukung modul asrama? (boarding/both)
     */
    public function supportsBoarding(): bool
    {
        return $this->boarding_type !== 'non_boarding';
    }

    protected $casts = [
        'established_date' => 'date',
        'accreditation_year' => 'integer',
        'land_area' => 'decimal:2',
        'building_area' => 'decimal:2',
        'is_active' => 'boolean',
        'kopsis_active' => 'boolean',
        'nilai_turunan_locked' => 'boolean',
        'document_visual_settings' => 'array',
    ];

    protected $appends = ['level_text', 'status_text'];

    /**
     * Nama kepala sekolah + gelar akademik untuk dokumen.
     */
    public function getPrincipalFullNameAttribute(): string
    {
        return app(SchoolLeaderService::class)
            ->forSchool($this)['display_name'];
    }

    /**
     * NUPY kepala sekolah; fallback ke NIP atau NUPY GTK.
     */
    public function getPrincipalNupyDisplayAttribute(): string
    {
        return app(SchoolLeaderService::class)
            ->forSchool($this)['nupy'];
    }

    // ── Relationships ──────────────────────────────────────────────

    public function workUnit(): BelongsTo
    {
        return $this->belongsTo(WorkUnit::class);
    }

    public function principalUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'principal_user_id');
    }

    /**
     * Master jurusan Kelas 11 & 12 milik sekolah ini.
     */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class);
    }

    public function province()
    {
        return $this->belongsTo(Province::class, 'province_code', 'code');
    }

    public function city()
    {
        return $this->belongsTo(City::class, 'city_code', 'code');
    }

    public function district()
    {
        return $this->belongsTo(District::class, 'district_code', 'code');
    }

    public function village()
    {
        return $this->belongsTo(Village::class, 'village_code', 'code');
    }

    public function operationalLinks()
    {
        return $this->hasMany(SchoolUnitLink::class, 'primary_school_id');
    }

    public function primaryLinks()
    {
        return $this->hasMany(SchoolUnitLink::class, 'operational_school_id');
    }

    // ── Accessors ─────────────────────────────────────────────────

    public function getLevelTextAttribute(): string
    {
        return match ($this->school_level) {
            'sd' => 'Sekolah Dasar (SD)',
            'smp' => 'Sekolah Menengah Pertama (SMP)',
            'sma' => 'Sekolah Menengah Atas (SMA)',
            'smk' => 'Sekolah Menengah Kejuruan (SMK)',
            'pps' => 'PPS Diniyah (Wustho & Ulya)',
            default => ucfirst($this->school_level ?? ''),
        };
    }

    /**
     * Tingkat akhir (kelas yang diluluskan) menurut jenjang satuan pendidikan.
     *
     * PPS Diniyah menempuh 6 tahun: Wustho kelas 7–9 lalu Ulya kelas 10–12.
     * Kelas 9 BUKAN akhir jenjang — santri naik ke Ulya, bukan lulus.
     *
     * @return array<int, int>
     */
    public static function finalLevelsFor(?string $schoolLevel): array
    {
        return match ($schoolLevel) {
            'sd' => [6],
            'smp' => [9],
            'sma', 'smk' => [12],
            'pps' => [12],
            default => [6, 9, 12],
        };
    }

    public function isFinalLevel(int $level): bool
    {
        return in_array($level, self::finalLevelsFor($this->school_level), true);
    }

    public function getStatusTextAttribute(): string
    {
        return match ($this->school_status) {
            'negeri' => 'Negeri',
            'swasta' => 'Swasta',
            default => ucfirst($this->school_status ?? ''),
        };
    }

    public function getFullAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address,
            $this->village?->name,
            $this->district?->name,
            $this->city?->display_name,
            $this->province?->name,
            $this->postal_code ? "{$this->postal_code}" : null,
        ]);

        return implode(', ', $parts);
    }

    public function getLogoUrlAttribute(): string
    {
        if ($this->logo_path) {
            return asset('storage/'.$this->logo_path);
        }

        return asset('build/images/avatar-1.jpg');
    }

    // ── Scopes ────────────────────────────────────────────────────

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeLevel($q, $l)
    {
        return $q->where('school_level', $l);
    }

    /**
     * Mode pembulatan nilai sekolah ini (berlaku semua rombel & periode).
     */
    public function nilaiRounding(): string
    {
        return \App\Support\NilaiRounding::normalize($this->nilai_rounding ?: \App\Support\NilaiRounding::NEAREST);
    }
}
