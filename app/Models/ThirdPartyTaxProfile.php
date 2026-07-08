<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Profil fiscal et social d'un tiers (régime, retenues applicables, exonérations, certificats). */
class ThirdPartyTaxProfile extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'third_party_id', 'tax_regime', 'is_taxable', 'withholding_codes', 'exemptions',
        'exemption_from', 'exemption_until', 'fiscal_cert_no', 'fiscal_cert_valid_until',
        'social_status', 'social_cert_valid_until', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_taxable' => 'boolean',
            'withholding_codes' => 'array',
            'exemption_from' => 'date',
            'exemption_until' => 'date',
            'fiscal_cert_valid_until' => 'date',
            'social_cert_valid_until' => 'date',
        ];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }
}
