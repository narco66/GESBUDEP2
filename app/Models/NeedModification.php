<?php

namespace App\Models;

use App\Enums\NeedModificationStatus;
use App\Enums\NeedModificationType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal UNIFIÉ des événements de modification d'une Expression de besoins (Lot 1) : retour ciblé,
 * révision, complément, réduction, réouverture, annulation. Porte le motif, les champs déverrouillés,
 * l'analyse d'impact figée, les validations à reprendre et l'autorisation éventuelle.
 */
class NeedModification extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'need_id', 'need_version_id', 'type', 'status', 'change_type', 'reason',
        'unlocked_fields', 'impact', 'validations_to_reset', 'amount_before', 'amount_after',
        'correction_due_date', 'correction_priority', 'organization_unit_id',
        'requested_by', 'requested_at', 'authorized_by', 'authorization_reference',
        'decided_by', 'decided_at', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'unlocked_fields' => 'array',
            'impact' => 'array',
            'validations_to_reset' => 'array',
            'metadata' => 'array',
            'amount_before' => 'decimal:4',
            'amount_after' => 'decimal:4',
            'correction_due_date' => 'date',
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function typeEnum(): ?NeedModificationType
    {
        return NeedModificationType::tryFrom((string) $this->type);
    }

    public function statusEnum(): ?NeedModificationStatus
    {
        return NeedModificationStatus::tryFrom((string) $this->status);
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(NeedVersion::class, 'need_version_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}
