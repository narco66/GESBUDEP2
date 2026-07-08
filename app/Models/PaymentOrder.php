<?php

namespace App\Models;

use App\Enums\PaymentOrderStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentOrder extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Statuts « verrouillés » : le mandat signé/transmis/pris en charge/payé est immuable. */
    private const LOCKED_STATUSES = [
        'signed', 'accounted', 'ready_to_transmit', 'issued', 'transmitted', 'received',
        'taken_charge', 'partially_paid', 'fully_paid', 'paid', 'executed',
        'rejected', 'visa_refused', 'rejected_by_accountant', 'cancelled', 'rectified', 'reissued', 'closed', 'archived',
    ];

    /**
     * Champs de fond figés une fois l'ordonnancement verrouillé (montants, rattachements, mandat).
     * `order_type` n'y figure pas : la classification (unique/définitif/rectificative…) reste une
     * transition métier légitime (ex. marquage définitif), au même titre que le statut.
     */
    private const PROTECTED_ATTRIBUTES = [
        'ordered_amount', 'gross_amount', 'withholdings_amount', 'net_amount',
        'liquidation_id', 'need_id', 'commitment_id', 'third_party_id', 'currency_id',
        'mandate_number',
    ];

    protected $fillable = [
        'exercise_id', 'liquidation_id', 'need_id', 'commitment_id', 'third_party_id', 'parent_payment_order_id',
        'reference', 'order_type', 'version', 'current_step', 'confidentiality',
        'mandate_number', 'mandate_date', 'order_date',
        'ordered_amount', 'gross_amount', 'withholdings_amount', 'net_amount', 'exchange_rate',
        'beneficiary_name', 'beneficiary_account',
        'currency_id', 'status', 'created_by', 'manager_id', 'controller_id', 'ordonnateur_id',
        'issued_by', 'signed_by', 'taken_charge_by',
        'submitted_at', 'approved_at', 'signed_at', 'accounted_at', 'transmitted_at', 'taken_charge_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'mandate_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'signed_at' => 'datetime',
            'accounted_at' => 'datetime',
            'transmitted_at' => 'datetime',
            'taken_charge_at' => 'datetime',
            'ordered_amount' => 'decimal:4',
            'gross_amount' => 'decimal:4',
            'withholdings_amount' => 'decimal:4',
            'net_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'version' => 'integer',
            'current_step' => 'integer',
        ];
    }

    /**
     * Immuabilité de l'ordonnancement signé/transmis (règle métier cible) : une fois verrouillé, les
     * données de fond (montants, rattachements, mandat) ne peuvent plus être modifiées ni le dossier
     * supprimé — toute correction relève d'une rectification/réémission. Les transitions de statut
     * restent permises (prise en charge, paiement, etc.).
     */
    protected static function booted(): void
    {
        static::updating(function (self $order): void {
            if (! in_array($order->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($order->isDirty($attr)) {
                    throw new \RuntimeException("Ordonnancement verrouillé : le champ « {$attr} » d'un mandat signé/transmis est immuable.");
                }
            }
        });

        static::deleting(function (self $order): void {
            if (in_array($order->status, self::LOCKED_STATUSES, true)) {
                throw new \RuntimeException('Un mandat signé/transmis/pris en charge ne peut pas être supprimé.');
            }
        });
    }

    /** Statut typé (PaymentOrderStatus) dérivé de la colonne `status`. */
    public function statusEnum(): ?PaymentOrderStatus
    {
        return PaymentOrderStatus::tryFrom((string) $this->status);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function liquidation(): BelongsTo
    {
        return $this->belongsTo(Liquidation::class);
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_payment_order_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_payment_order_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function ordonnateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordonnateur_id');
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function withholdings(): HasMany
    {
        return $this->hasMany(PaymentOrderWithholding::class);
    }

    public function mandates(): HasMany
    {
        return $this->hasMany(PaymentMandate::class);
    }

    public function batchItems(): HasMany
    {
        return $this->hasMany(MandateBatchItem::class);
    }

    public function accountingAcceptances(): HasMany
    {
        return $this->hasMany(AccountingAcceptance::class);
    }

    /** Décision comptable courante (la plus récente) sur cet ordonnancement. */
    public function accountingAcceptance(): HasOne
    {
        return $this->hasOne(AccountingAcceptance::class)->latestOfMany();
    }

    /** Mandat courant (le plus récent en version) de cet ordonnancement. */
    public function mandate(): HasOne
    {
        return $this->hasOne(PaymentMandate::class)->latestOfMany('version');
    }
}
