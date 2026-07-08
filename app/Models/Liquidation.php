<?php

namespace App\Models;

use App\Enums\LiquidationStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Liquidation extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Statuts « verrouillés » : la liquidation validée/comptabilisée/transmise/rectifiée est immuable. */
    private const LOCKED_STATUSES = [
        'validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered',
        'rejected', 'visa_refused', 'cancelled', 'rectified', 'closed', 'archived',
    ];

    /**
     * Champs de fond figés une fois la liquidation verrouillée (montants, imputation, rattachements).
     * `liquidation_type` en est exclu : il reste reclassable en « définitive » après validation (le
     * marquage définitif ne touche à aucun montant).
     */
    private const PROTECTED_ATTRIBUTES = [
        'gross_amount', 'taxes_amount', 'deductions_amount', 'penalties_amount', 'advances_amount', 'net_amount',
        'invoiced_amount', 'eligible_amount', 'accepted_amount', 'rejected_amount',
        'retention_guarantee', 'retention_fiscal', 'retention_social', 'credit_notes_amount', 'discounts_amount',
        'commitment_id', 'need_id', 'currency_id',
    ];

    protected $fillable = [
        'exercise_id', 'commitment_id', 'need_id', 'parent_liquidation_id', 'receipt_id', 'supplier_invoice_id',
        'reference', 'liquidation_type', 'version', 'current_step', 'confidentiality',
        'invoice_reference', 'invoice_date',
        'gross_amount', 'taxes_amount', 'deductions_amount', 'penalties_amount', 'advances_amount', 'net_amount',
        'invoiced_amount', 'eligible_amount', 'accepted_amount', 'rejected_amount',
        'retention_guarantee', 'retention_fiscal', 'retention_social', 'credit_notes_amount', 'discounts_amount',
        'exchange_rate', 'currency_id', 'status', 'created_by', 'manager_id', 'certified_by', 'validated_by', 'authority_id',
        'submitted_at', 'certified_at', 'validated_at', 'accounted_at', 'transmitted_at',
        'service_period_start', 'service_period_end', 'has_blocking_reserve',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'service_period_start' => 'date',
            'service_period_end' => 'date',
            'submitted_at' => 'datetime',
            'certified_at' => 'datetime',
            'validated_at' => 'datetime',
            'accounted_at' => 'datetime',
            'transmitted_at' => 'datetime',
            'gross_amount' => 'decimal:4',
            'taxes_amount' => 'decimal:4',
            'deductions_amount' => 'decimal:4',
            'penalties_amount' => 'decimal:4',
            'advances_amount' => 'decimal:4',
            'net_amount' => 'decimal:4',
            'invoiced_amount' => 'decimal:4',
            'eligible_amount' => 'decimal:4',
            'accepted_amount' => 'decimal:4',
            'rejected_amount' => 'decimal:4',
            'retention_guarantee' => 'decimal:4',
            'retention_fiscal' => 'decimal:4',
            'retention_social' => 'decimal:4',
            'credit_notes_amount' => 'decimal:4',
            'discounts_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'version' => 'integer',
            'current_step' => 'integer',
            'has_blocking_reserve' => 'boolean',
        ];
    }

    /**
     * Immuabilité de la liquidation validée (règle métier cible) : une fois verrouillée, les
     * données de fond (montants, imputation, rattachements, type) ne peuvent plus être modifiées
     * ni la liquidation supprimée — toute correction relève d'une rectification/nouvelle version.
     * Les transitions de statut/étape restent permises (comptabilisation, transmission, etc.).
     */
    protected static function booted(): void
    {
        static::updating(function (self $liquidation): void {
            if (! in_array($liquidation->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($liquidation->isDirty($attr)) {
                    throw new \RuntimeException("Liquidation verrouillée : le champ « {$attr} » d'une liquidation validée/comptabilisée est immuable.");
                }
            }
        });

        static::deleting(function (self $liquidation): void {
            if (in_array($liquidation->status, self::LOCKED_STATUSES, true)) {
                throw new \RuntimeException('Une liquidation validée/comptabilisée/transmise ne peut pas être supprimée.');
            }
        });
    }

    /** Statut typé (LiquidationStatus) dérivé de la colonne `status`. */
    public function statusEnum(): ?LiquidationStatus
    {
        return LiquidationStatus::tryFrom((string) $this->status);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_liquidation_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_liquidation_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function certifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'certified_by');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authority_id');
    }

    public function paymentOrders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }
}
