<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne de retenue/reversement d'un paiement : chaque retenue (TVA, garantie, fiscale, sociale) est
 * suivie séparément, au prorata de la tranche réglée, avec son organisme de reversement, son compte
 * et son statut. Reste liée au paiement (et au mandat) d'origine.
 */
class PaymentWithholding extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'payment_id', 'code', 'label', 'base', 'rate', 'amount',
        'reversal_beneficiary', 'account_code', 'due_date', 'reversal_status', 'reversal_payment_id',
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function reversalPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'reversal_payment_id');
    }
}
