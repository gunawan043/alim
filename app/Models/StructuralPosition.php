<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StructuralPosition extends Model
{
    use HasUuids;

    protected $table = 'structural_positions';

    protected $fillable = [
        'code',
        'name',
        'level',
        'hierarchy_level',
        'description',
        'is_active',
        'jenis_gtk_id',
        'role_id',
        'domain_id',
        'kategori',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'hierarchy_level' => 'integer',
        'urutan' => 'integer',
    ];

    /**
     * Jenis GTK relationship.
     */
    public function jenisGtk()
    {
        return $this->belongsTo(JenisGtk::class, 'jenis_gtk_id');
    }

    /**
     * Role relationship.
     */
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Domain relationship.
     *
     * The domain is the workspace-level permission bucket this position belongs to.
     * During the cutover period, role_id remains valid; domain_id is the canonical
     * permission-grant key.
     */
    public function domain()
    {
        return $this->belongsTo(Domain::class, 'domain_id');
    }

    /**
     * Active structural positions scope.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Assignments for this position.
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(StructuralAssignment::class, 'position_id');
    }

    /**
     * Active assignments for this position.
     */
    public function activeAssignments(): HasMany
    {
        return $this->assignments()->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', today());
            })
            ->whereDate('start_date', '<=', today());
    }
}
