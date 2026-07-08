<?php

namespace App\Models;

use App\Enums\ActingType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prise de fonction temporaire (Lot 5) : intérim ou suppléance datés. La personne `acting_user` agit
 * pour le `titular_user` pendant [start_date, end_date] sans altérer l'affectation du titulaire.
 */
class ActingAssignment extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'acting_user_id', 'titular_user_id', 'position_id', 'organization_unit_id',
        'role_name', 'type', 'start_date', 'end_date', 'status', 'reason', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function typeEnum(): ?ActingType
    {
        return ActingType::tryFrom((string) $this->type);
    }

    /** @param  Builder<ActingAssignment>  $query */
    public function scopeActiveOn(Builder $query, string $day): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('start_date', '<=', $day)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $day));
    }

    public function actingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acting_user_id');
    }

    public function titularUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'titular_user_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }
}
