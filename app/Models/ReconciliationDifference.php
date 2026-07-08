<?php

namespace App\Models;

use App\Enums\AnomalySeverity;
use App\Enums\DifferenceStatus;
use App\Enums\ReconciliationType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Écart de rapprochement DÉTECTÉ et persisté (§23). Le rapprochement lui-même est recalculé depuis les
 * sources (cadrage : persistance ciblée) ; seul l'écart, qui porte un cycle de vie et une action
 * corrective, est stocké. Un écart clôturé/régularisé est immuable en suppression.
 */
class ReconciliationDifference extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'reference', 'exercise_id', 'reconciliation_type', 'difference_kind',
        'left_type', 'left_id', 'right_type', 'right_id',
        'expected_amount', 'observed_amount', 'difference_amount', 'severity', 'status',
        'description', 'cause', 'organization_unit_id', 'responsible_id', 'due_date',
        'detected_by', 'detected_at', 'resolved_by', 'resolved_at', 'anomaly_id', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'observed_amount' => 'decimal:2',
            'difference_amount' => 'decimal:2',
            'due_date' => 'date',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (ReconciliationDifference $diff) {
            $locked = [DifferenceStatus::Closed->value, DifferenceStatus::Regularized->value];
            if (in_array($diff->getOriginal('status'), $locked, true)) {
                throw new RuntimeException('Un écart clôturé ou régularisé est immuable et ne peut pas être supprimé.');
            }
        });
    }

    public function typeEnum(): ?ReconciliationType
    {
        return ReconciliationType::tryFrom((string) $this->reconciliation_type);
    }

    public function severityEnum(): ?AnomalySeverity
    {
        return AnomalySeverity::tryFrom((string) $this->severity);
    }

    public function statusEnum(): ?DifferenceStatus
    {
        return DifferenceStatus::tryFrom((string) $this->status);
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

    public function anomaly(): BelongsTo
    {
        return $this->belongsTo(Anomaly::class);
    }
}
