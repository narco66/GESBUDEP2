<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Transmission d'un lot de paiement à la banque (avec clé d'idempotence anti double transmission) :
 * canal, référence fournisseur, statut (sent → accepted → executed | rejected) et réponse.
 */
class BankTransmission extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'payment_batch_id', 'reference', 'idempotency_key', 'channel', 'provider', 'provider_reference',
        'status', 'transmitted_by', 'transmitted_at', 'response_payload', 'reason',
    ];

    protected function casts(): array
    {
        return ['transmitted_at' => 'datetime', 'response_payload' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(PaymentBatch::class, 'payment_batch_id');
    }
}
