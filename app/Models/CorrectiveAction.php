<?php

namespace App\Models;

use App\Enums\ActionPlanStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Action individuelle d'un plan d'action correctif (§26) : responsable, échéance, avancement, preuve. */
class CorrectiveAction extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'plan_id', 'title', 'description', 'responsible_id', 'due_date',
        'priority', 'status', 'progress', 'proof', 'comment', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'progress' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function statusEnum(): ?ActionPlanStatus
    {
        return ActionPlanStatus::tryFrom((string) $this->status);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CorrectiveActionPlan::class, 'plan_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }
}
