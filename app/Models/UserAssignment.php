<?php

namespace App\Models;

use App\Enums\UserAssignmentStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserAssignment extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'user_id',
        'organization_unit_id',
        'position_id',
        'start_date',
        'end_date',
        'is_primary',
        'status',
        'reason',
        'observations',
        'supervisor_id',
        'validated_by',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_primary' => 'boolean',
            'status' => UserAssignmentStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(AssignmentScope::class);
    }

    /** Affectation effective à la date du jour (statut actif + période valide). */
    public function isCurrentlyActive(): bool
    {
        if ($this->status !== UserAssignmentStatus::Active) {
            return false;
        }

        $today = now()->startOfDay();

        if ($this->start_date && $this->start_date->gt($today)) {
            return false;
        }

        if ($this->end_date && $this->end_date->lt($today)) {
            return false;
        }

        return true;
    }

    /** @param  Builder<UserAssignment>  $query */
    public function scopeCurrentlyActive(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query
            ->where('status', UserAssignmentStatus::Active->value)
            ->whereDate('start_date', '<=', $today)
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today));
    }

    /** @param  Builder<UserAssignment>  $query */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }
}
