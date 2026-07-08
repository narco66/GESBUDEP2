<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Prise en charge comptable : décision motivée de l'Agent comptable sur un ordonnancement transmis
 * (prise en charge → payable, ou rejet/retour motivé). Immuable une fois décidée.
 */
class AccountingAcceptance extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Une décision comptable enregistrée est immuable (traçabilité). */
    private const PROTECTED_ATTRIBUTES = ['payment_order_id', 'decision', 'amount', 'accountant_id'];

    protected $fillable = [
        'payment_order_id', 'mandate_batch_id', 'payment_mandate_id', 'reference',
        'decision', 'amount', 'account_code', 'accountant_id', 'decided_at', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'amount' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $acceptance): void {
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($acceptance->isDirty($attr)) {
                    throw new \RuntimeException("Prise en charge comptable figée : le champ « {$attr} » est immuable.");
                }
            }
        });

        static::deleting(function (self $acceptance): void {
            throw new \RuntimeException('Une décision de prise en charge comptable ne peut pas être supprimée.');
        });
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MandateBatch::class, 'mandate_batch_id');
    }

    public function accountant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_id');
    }
}
