<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mandat de paiement : acte signé par l'ordonnateur donnant l'ordre de payer, rattaché à un
 * ordonnancement. Une fois signé, il est IMMUABLE (montant, rattachement, signataire, empreinte) —
 * toute correction relève d'une nouvelle version (rectification/réémission de l'ordonnancement).
 */
class PaymentMandate extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Statuts verrouillés : un mandat signé/transmis/annulé est immuable. */
    private const LOCKED_STATUSES = ['signed', 'superseded', 'cancelled'];

    /** Champs de fond figés une fois le mandat signé. */
    private const PROTECTED_ATTRIBUTES = [
        'payment_order_id', 'delegation_id', 'amount', 'signatory_id', 'signature_hash', 'reference',
    ];

    protected $fillable = [
        'payment_order_id', 'delegation_id', 'reference', 'mandate_date',
        'amount', 'currency_id', 'beneficiary_name', 'beneficiary_account',
        'signatory_id', 'signed_at', 'signature_hash', 'status', 'version', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'mandate_date' => 'date',
            'signed_at' => 'datetime',
            'amount' => 'decimal:4',
            'version' => 'integer',
        ];
    }

    /**
     * Immuabilité du mandat signé : les données de fond ne peuvent plus être modifiées ni le mandat
     * supprimé une fois verrouillé. Les transitions de statut (annulation, remplacement) restent
     * permises tant qu'aucun champ protégé n'est modifié.
     */
    protected static function booted(): void
    {
        static::updating(function (self $mandate): void {
            if (! in_array($mandate->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($mandate->isDirty($attr)) {
                    throw new \RuntimeException("Mandat verrouillé : le champ « {$attr} » d'un mandat signé est immuable.");
                }
            }
        });

        static::deleting(function (self $mandate): void {
            if (in_array($mandate->status, self::LOCKED_STATUSES, true)) {
                throw new \RuntimeException('Un mandat signé ne peut pas être supprimé.');
            }
        });
    }

    public function paymentOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class);
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(OrdonnateurDelegation::class, 'delegation_id');
    }

    public function signatory(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signatory_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
