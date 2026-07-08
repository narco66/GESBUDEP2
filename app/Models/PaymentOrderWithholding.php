<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de retenue/reversement d'un ordonnancement : chaque retenue (TVA, garantie, fiscale, sociale)
 * est suivie séparément avec son bénéficiaire de reversement, son compte et son statut de reversement.
 */
class PaymentOrderWithholding extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'payment_order_id', 'code', 'label', 'base', 'rate', 'amount',
        'reversal_beneficiary', 'account_code', 'due_date', 'reversal_status',
    ];

    protected function casts(): array
    {
        return [
            'base' => 'decimal:4',
            'rate' => 'decimal:4',
            'amount' => 'decimal:4',
            'due_date' => 'date',
        ];
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }
}
