<?php

namespace App\Models;

use App\Enums\ActionPlanStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Plan d'action correctif (§26) issu d'une anomalie, d'un écart, d'une alerte, d'un audit, d'un rapport
 * ou d'un indicateur dégradé. Regroupe des actions (`corrective_actions`) et porte un cycle de vie
 * (ActionPlanStatus). Un plan clôturé est immuable en suppression.
 */
class CorrectiveActionPlan extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'reference', 'exercise_id', 'title', 'description', 'origin', 'source_type', 'source_id',
        'priority', 'status', 'responsible_id', 'due_date', 'progress', 'organization_unit_id',
        'created_by', 'validated_by', 'validated_at', 'closure_comment', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'validated_at' => 'datetime',
            'progress' => 'integer',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (CorrectiveActionPlan $plan) {
            if ($plan->getOriginal('status') === ActionPlanStatus::Closed->value) {
                throw new RuntimeException('Un plan d\'action clôturé est immuable et ne peut pas être supprimé.');
            }
        });
    }

    public function statusEnum(): ?ActionPlanStatus
    {
        return ActionPlanStatus::tryFrom((string) $this->status);
    }

    public function isOpen(): bool
    {
        return $this->statusEnum()?->isOpen() ?? true;
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(CorrectiveAction::class, 'plan_id');
    }
}
