<?php

namespace App\Models;

use App\Enums\AlertLevel;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerte persistée (§25) : classée par priorité, assortie d'une échéance, susceptible d'être acquittée,
 * résolue ou escaladée. Contrairement aux notifications (push éphémère), l'alerte est requêtable et
 * historisée pour le tableau de bord des risques et le suivi des actions.
 */
class Alert extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'reference', 'exercise_id', 'type', 'level', 'title', 'message',
        'entity_type', 'entity_id', 'organization_unit_id', 'status', 'due_date',
        'acknowledged_by', 'acknowledged_at', 'resolved_by', 'resolved_at', 'escalated_at', 'raised_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
            'escalated_at' => 'datetime',
            'raised_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function levelEnum(): ?AlertLevel
    {
        return AlertLevel::tryFrom((string) $this->level);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['resolved', 'closed'], true);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
