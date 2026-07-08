<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ligne d'un lot de paiement : rattache un paiement au lot, avec sa décision d'exécution bancaire. */
class PaymentBatchItem extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['payment_batch_id', 'payment_id', 'amount', 'status'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_batch_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
