<?php

namespace App\Models;

use App\Enums\AnomalySeverity;
use App\Enums\AnomalyStatus;
use App\Enums\AnomalyType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Registre transversal des anomalies (§24) détectées automatiquement ou manuellement sur la chaîne de
 * la dépense. Portée par un cycle de vie (AnomalyStatus) et journalisée via `anomaly_actions`. Une
 * anomalie CLÔTURÉE est immuable (protégée en suppression) : sa réouverture passe par le workflow.
 */
class Anomaly extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'reference', 'exercise_id', 'category', 'severity', 'status', 'title', 'description',
        'source', 'entity_type', 'entity_id', 'organization_unit_id', 'amount',
        'detected_by', 'detected_at', 'assigned_to', 'assigned_at', 'closed_by', 'closed_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'detected_at' => 'datetime',
            'assigned_at' => 'datetime',
            'closed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Immuabilité : une anomalie clôturée ne peut pas être supprimée (piste d'audit préservée).
        static::deleting(function (Anomaly $anomaly) {
            if ($anomaly->getOriginal('status') === AnomalyStatus::Closed->value) {
                throw new RuntimeException('Une anomalie clôturée est immuable et ne peut pas être supprimée.');
            }
        });
    }

    public function typeEnum(): ?AnomalyType
    {
        return AnomalyType::tryFrom((string) $this->category);
    }

    public function severityEnum(): ?AnomalySeverity
    {
        return AnomalySeverity::tryFrom((string) $this->severity);
    }

    public function statusEnum(): ?AnomalyStatus
    {
        return AnomalyStatus::tryFrom((string) $this->status);
    }

    public function isOpen(): bool
    {
        return $this->statusEnum()?->isOpen() ?? true;
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function detectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'detected_by');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(AnomalyAction::class)->orderByDesc('performed_at');
    }
}
