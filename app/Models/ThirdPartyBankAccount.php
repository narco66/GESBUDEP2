<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compte bancaire d'un tiers. Une fois VALIDÉ (active/verified), ses données d'identité sont figées :
 * toute modification passe par le workflow contrôlé de changement bancaire (BankAccountChange), qui
 * remet le compte en vérification avant d'appliquer la nouvelle valeur. Ces coordonnées ne doivent
 * jamais être modifiées directement depuis un Engagement/Liquidation/Ordonnancement/Paiement.
 */
class ThirdPartyBankAccount extends Model
{
    use HasUuidPrimaryKey;

    /** Statuts « validés » : les identifiants du compte sont alors figés (hors workflow de changement). */
    private const LOCKED_STATUSES = ['active', 'verified'];

    /** Champs d'identité figés une fois le compte validé. */
    private const PROTECTED_ATTRIBUTES = [
        'iban_or_account', 'account_holder', 'account_number', 'swift_bic', 'bank_code', 'currency_id',
    ];

    protected $fillable = [
        'third_party_id', 'bank_name', 'agency', 'country_code', 'account_holder', 'account_number',
        'iban_or_account', 'swift_bic', 'bank_code', 'branch_code', 'rib_key', 'currency_id',
        'is_primary', 'status', 'verified_at', 'verified_by', 'effective_date', 'end_date',
        'justification_ref', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
            'effective_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * Immuabilité des identifiants d'un compte validé : les coordonnées ne peuvent pas être modifiées
     * directement une fois le compte validé — la correction relève du workflow de changement contrôlé,
     * qui remet d'abord le compte en vérification (statut « pending ») avant d'appliquer la nouvelle
     * valeur (la garde ne se déclenche donc que sur une modification directe et non contrôlée).
     */
    protected static function booted(): void
    {
        static::updating(function (self $account): void {
            if (! in_array($account->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($account->isDirty($attr)) {
                    throw new \RuntimeException("Compte bancaire verrouillé : le champ « {$attr} » d'un compte validé doit passer par le workflow de changement bancaire.");
                }
            }
        });
    }

    /** Le compte est-il validé/exploitable pour un règlement ? */
    public function isValidated(): bool
    {
        return in_array($this->status, self::LOCKED_STATUSES, true);
    }

    /** Coordonnée bancaire masquée partiellement pour l'affichage (4 premiers + 4 derniers caractères). */
    public function maskedAccount(): string
    {
        $value = preg_replace('/\s+/', '', (string) $this->iban_or_account);
        $len = strlen($value);
        if ($len <= 8) {
            return $len > 0 ? str_repeat('*', $len) : '—';
        }

        return substr($value, 0, 4).str_repeat('*', $len - 8).substr($value, -4);
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
