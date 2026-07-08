<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /**
     * Statuts « verrouillés » : un ordre signé, transmis à la banque, exécuté ou aval est immuable et
     * ne peut être ni modifié dans ses données de fond ni supprimé. Les transitions de statut restent
     * permises (exécution → confirmation → rapprochement, etc.).
     */
    private const LOCKED_STATUSES = [
        'signed', 'ready_to_transmit', 'transmitted', 'received_by_bank', 'in_bank_processing',
        'executed', 'partially_executed', 'regularized', 'in_accounting', 'accounted',
        'in_reconciliation', 'reconciled', 'partially_paid', 'fully_paid', 'paid',
        'rejected_by_bank', 'rejected', 'cancelled', 'closed', 'archived',
    ];

    /** Champs de fond figés une fois le paiement verrouillé (montant, rattachements, compte, mode). */
    private const PROTECTED_ATTRIBUTES = [
        'amount', 'payment_order_id', 'currency_id', 'reference', 'payment_method',
        'third_party_bank_account_id', 'liquidation_id', 'commitment_id', 'need_id', 'payment_mandate_id',
    ];

    protected $fillable = [
        'exercise_id', 'payment_order_id', 'need_id', 'commitment_id', 'liquidation_id', 'payment_mandate_id',
        'batch_id', 'third_party_bank_account_id', 'payer_account_id', 'parent_payment_id', 'version',
        'reference', 'payment_method', 'payment_type', 'current_step', 'confidentiality',
        'payment_date', 'scheduled_date', 'due_date', 'priority', 'value_date', 'amount',
        'gross_amount', 'withholdings_amount', 'exchange_rate', 'counter_value_amount', 'currency_id', 'bank_reference', 'status',
        'created_by', 'manager_id', 'accountant_id', 'validated_by', 'executed_by', 'programmed_by',
        'submitted_at', 'validated_at', 'executed_at', 'cancelled_at', 'programmed_at',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'scheduled_date' => 'date',
            'due_date' => 'date',
            'value_date' => 'date',
            'amount' => 'decimal:4',
            'gross_amount' => 'decimal:4',
            'withholdings_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'counter_value_amount' => 'decimal:4',
            'version' => 'integer',
            'current_step' => 'integer',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
            'executed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'programmed_at' => 'datetime',
        ];
    }

    /**
     * Immuabilité du paiement signé/transmis/exécuté (règle métier cible) : une fois verrouillé, les
     * données de fond (montant, rattachements, compte, mode) ne peuvent plus être modifiées ni le
     * paiement supprimé — toute correction relève d'une régularisation versionnée. Les transitions de
     * statut restent permises.
     */
    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            if (! in_array($payment->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($payment->isDirty($attr)) {
                    throw new \RuntimeException("Paiement verrouillé : le champ « {$attr} » d'un paiement signé/transmis/exécuté est immuable.");
                }
            }
        });

        static::deleting(function (self $payment): void {
            if (in_array($payment->status, self::LOCKED_STATUSES, true)) {
                throw new \RuntimeException('Un paiement signé/transmis/exécuté ne peut pas être supprimé.');
            }
        });
    }

    /** Statut typé (PaymentStatus) dérivé de la colonne `status`. */
    public function statusEnum(): ?PaymentStatus
    {
        return PaymentStatus::tryFrom((string) $this->status);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function liquidation(): BelongsTo
    {
        return $this->belongsTo(Liquidation::class);
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function mandate(): BelongsTo
    {
        return $this->belongsTo(PaymentMandate::class, 'payment_mandate_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_payment_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_payment_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyBankAccount::class, 'third_party_bank_account_id');
    }

    public function payerAccount(): BelongsTo
    {
        return $this->belongsTo(PayerAccount::class);
    }

    public function withholdings(): HasMany
    {
        return $this->hasMany(PaymentWithholding::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
