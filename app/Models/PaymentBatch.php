<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lot de paiement : regroupement de paiements validés (multi-mandats/multi-bénéficiaires) sur un même
 * compte payeur et une même devise, pour signature/co-signature bancaire puis transmission à la banque.
 */
class PaymentBatch extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'reference', 'batch_date', 'payer_account_id', 'currency_id',
        'total_amount', 'items_count', 'status', 'requires_cosign',
        'created_by', 'signed_by', 'signed_at', 'transmitted_by', 'transmitted_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'batch_date' => 'date',
            'signed_at' => 'datetime',
            'transmitted_at' => 'datetime',
            'total_amount' => 'decimal:4',
            'items_count' => 'integer',
            'requires_cosign' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentBatchItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'batch_id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(PaymentBatchSignature::class);
    }

    public function transmissions(): HasMany
    {
        return $this->hasMany(BankTransmission::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function payerAccount(): BelongsTo
    {
        return $this->belongsTo(PayerAccount::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
