<?php

namespace App\Models;

use App\Enums\ThirdPartyStatus;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ThirdParty extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    /** Statuts « verrouillés » : un tiers validé/bloqué/archivé fige ses identifiants. */
    private const LOCKED_STATUSES = ['validated', 'blocked', 'archived'];

    /** Identifiants figés une fois le tiers verrouillé (unicité + traçabilité). */
    private const PROTECTED_ATTRIBUTES = ['code', 'tax_id'];

    protected $fillable = [
        'type', 'is_person', 'code', 'legal_name', 'legal_status', 'commercial_name',
        'first_name', 'last_name', 'acronym', 'nationality', 'registration_country',
        'birth_or_creation_date', 'activity_sector', 'legal_form', 'statistical_no',
        'social_security_no', 'internal_supplier_no', 'tax_id', 'registration_no',
        'country_code', 'country_label',
        'address', 'city', 'region', 'po_box', 'phone', 'phone_secondary', 'email', 'website',
        'rep_name', 'rep_function', 'rep_phone', 'rep_email', 'rep_id_document', 'rep_mandate_valid_until',
        'parent_id', 'version', 'status', 'risk_level',
        'created_by', 'validated_by', 'validated_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_person' => 'boolean',
            'birth_or_creation_date' => 'date',
            'rep_mandate_valid_until' => 'date',
            'validated_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /**
     * Immuabilité des identifiants d'un tiers verrouillé (validé/bloqué/archivé) : le code et l'identité
     * fiscale ne peuvent plus changer — toute correction relève d'une nouvelle version/fusion. Les
     * transitions de statut et la mise à jour des coordonnées restent permises.
     */
    protected static function booted(): void
    {
        static::updating(function (self $tp): void {
            if (! in_array($tp->getOriginal('status'), self::LOCKED_STATUSES, true)) {
                return;
            }
            foreach (self::PROTECTED_ATTRIBUTES as $attr) {
                if ($tp->isDirty($attr)) {
                    throw new \RuntimeException("Tiers verrouillé : le champ « {$attr} » d'un tiers validé/bloqué est immuable.");
                }
            }
        });
    }

    /** Statut typé (ThirdPartyStatus) dérivé de la colonne `status`. */
    public function statusEnum(): ?ThirdPartyStatus
    {
        return ThirdPartyStatus::tryFrom((string) $this->status);
    }

    /** Le tiers est-il éligible à une nouvelle opération financière (actif/validé/qualifié) ? */
    public function isEligible(): bool
    {
        return in_array($this->status, ThirdPartyStatus::ELIGIBLE, true);
    }

    /** Nom d'affichage : raison sociale (morale) ou nom+prénoms (physique). */
    public function displayName(): string
    {
        if ($this->is_person && ($this->first_name || $this->last_name)) {
            return trim($this->first_name.' '.$this->last_name);
        }

        return (string) ($this->legal_name ?? $this->commercial_name ?? $this->code);
    }

    public function scopePartners($query)
    {
        return $query->whereIn('type', ['bilateral', 'multilateral', 'onu', 'partner']);
    }

    /** Tiers éligibles à une opération (référentiel). */
    public function scopeEligible($query)
    {
        return $query->whereIn('status', ThirdPartyStatus::ELIGIBLE);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(ThirdPartyBankAccount::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ThirdPartyCategory::class, 'third_party_category_links', 'third_party_id', 'third_party_category_id')->withTimestamps();
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ThirdPartyContact::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(ThirdPartyAddress::class);
    }

    public function taxProfile(): HasOne
    {
        return $this->hasOne(ThirdPartyTaxProfile::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ThirdPartyDocument::class);
    }

    public function risks(): HasMany
    {
        return $this->hasMany(ThirdPartyRisk::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(ThirdPartyBlock::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }
}
