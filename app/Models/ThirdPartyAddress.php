<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Adresse d'un tiers (principale, facturation, livraison…). */
class ThirdPartyAddress extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['third_party_id', 'address_type', 'address', 'city', 'region', 'country_code', 'po_box', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }
}
