<?php

namespace App\Models;

use App\Enums\CommitmentStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Commitment extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Statuts « verrouillés » : l'engagement visé/terminé est immuable (données de fond figées). */
    private const LOCKED_STATUSES = ['approved', 'vised', 'accounted', 'transmitted', 'closed', 'archived', 'cancelled', 'rejected', 'visa_refused'];

    /** Champs de fond figés une fois l'engagement verrouillé (montants, imputation, tiers, nature). */
    private const PROTECTED_ATTRIBUTES = [
        'total_amount', 'amount_ht', 'taxes_amount', 'amount_ttc', 'net_amount',
        'need_id', 'third_party_id', 'currency_id', 'engagement_type', 'pap_item_id',
    ];

    protected $fillable = [
        'exercise_id', 'need_id', 'parent_commitment_id', 'engagement_kind', 'pap_item_id', 'pap_status', 'third_party_id', 'contract_id', 'reference',
        'commitment_type', 'engagement_type', 'subject', 'description', 'acquisition_mode',
        'commitment_date', 'total_amount', 'amount_ht', 'taxes_amount', 'amount_ttc',
        'deductions_amount', 'advances_amount', 'discounts_amount', 'penalties_amount', 'net_amount', 'exchange_rate',
        'reduced_amount', 'reduced_at', 'reduced_by', 'reduction_reason',
        'currency_id', 'status', 'current_step', 'created_by', 'manager_id', 'validated_by', 'authority_id',
        'confidentiality', 'submitted_at', 'approved_at', 'engaged_at', 'version',
        'administrative_at', 'budget_controlled_by', 'budget_controlled_at',
    ];

    protected function casts(): array
    {
        return [
            'commitment_date' => 'date',
            'engaged_at' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'administrative_at' => 'datetime',
            'budget_controlled_at' => 'datetime',
            'total_amount' => 'decimal:4',
            'amount_ht' => 'decimal:4',
            'taxes_amount' => 'decimal:4',
            'amount_ttc' => 'decimal:4',
            'net_amount' => 'decimal:4',
            'reduced_amount' => 'decimal:4',
            'reduced_at' => 'datetime',
            'current_step' => 'integer',
            'version' => 'integer',
        ];
    }

    /**
     * Immuabilité de l'engagement visé (règle métier cible) : une fois verrouillé, les données de
     * fond (montants, imputation, tiers, nature) ne peuvent plus être modifiées ni l'engagement
     * supprimé — toute correction relève d'une nouvelle version ou d'un engagement modificatif.
     * Les transitions de statut/étape restent permises (comptabilisation, transmission, etc.).
     */
    protected static function booted(): void
    {
        static::updating(function (self $commitment): void {
            if (! in_array($commitment->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($commitment->isDirty($attr)) {
                    throw new \RuntimeException("Engagement verrouillé : le champ « {$attr} » d'un engagement visé/clôturé est immuable.");
                }
            }
        });

        static::deleting(function (self $commitment): void {
            if (in_array($commitment->status, self::LOCKED_STATUSES, true)) {
                throw new \RuntimeException('Un engagement visé/clôturé ne peut pas être supprimé.');
            }
        });
    }

    /** Statut typé (CommitmentStatus) dérivé de la colonne `status`. */
    public function statusEnum(): ?CommitmentStatus
    {
        return CommitmentStatus::tryFrom((string) $this->status);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authority_id');
    }

    public function budgetControlledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'budget_controlled_by');
    }

    public function papItem(): BelongsTo
    {
        return $this->belongsTo(PapItem::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CommitmentLine::class);
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }

    /** Engagement initial dont celui-ci est un partiel/complémentaire. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_commitment_id');
    }

    /** Engagements partiels/complémentaires rattachés. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_commitment_id');
    }

    public function reducedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reduced_by');
    }

    /** Montant net réellement engagé après dégagement éventuel (total − réductions). */
    public function netEngagedAmount(): float
    {
        return round((float) $this->total_amount - (float) $this->reduced_amount, 4);
    }
}
