<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Signature/co-signature apposée sur un lot de paiement (traçabilité + empreinte). */
class PaymentBatchSignature extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'payment_batch_id', 'bank_signatory_id', 'user_id', 'sequence', 'signed_at', 'signature_hash',
    ];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'sequence' => 'integer'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
