<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un bordereau de mandats : rattache un ordonnancement (et son mandat) au bordereau, et
 * porte la décision comptable ligne à ligne (en attente / pris en charge / rejeté / retourné).
 */
class MandateBatchItem extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'mandate_batch_id', 'payment_order_id', 'payment_mandate_id', 'amount', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MandateBatch::class, 'mandate_batch_id');
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function mandate(): BelongsTo
    {
        return $this->belongsTo(PaymentMandate::class, 'payment_mandate_id');
    }
}
