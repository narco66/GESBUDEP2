<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ligne d'un relevé bancaire (Lot 5) et son état de rapprochement vers un paiement (§17). */
class BankMovement extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'bank_statement_id', 'value_date', 'operation_date', 'label', 'bank_reference',
        'amount', 'direction', 'currency', 'matched_payment_id', 'match_status', 'matched_at',
    ];

    protected function casts(): array
    {
        return [
            'value_date' => 'date',
            'operation_date' => 'date',
            'amount' => 'decimal:2',
            'matched_at' => 'datetime',
        ];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function matchedPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'matched_payment_id');
    }
}
