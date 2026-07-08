<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role;

class Delegation extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'delegator_id', 'delegate_id', 'role_id', 'organization_unit_id', 'validation_level',
        'amount_limit', 'start_at', 'end_at', 'status', 'reason', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_limit' => 'decimal:4',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    /**
     * Délégations actives à une date donnée (statut actif + période couvrante). Lot 5 : la délégation
     * générique devient réellement applicable via cette portée.
     *
     * @param  Builder<Delegation>  $query
     */
    public function scopeActiveOn(Builder $query, string $day): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('start_at', '<=', $day)
            ->where(fn ($q) => $q->whereNull('end_at')->orWhereDate('end_at', '>=', $day));
    }

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    /** Permissions spécifiquement déléguées (si vide : toutes les permissions du rôle porté). */
    public function permissions(): HasMany
    {
        return $this->hasMany(DelegationPermission::class);
    }
}
