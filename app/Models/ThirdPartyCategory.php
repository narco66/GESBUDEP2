<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Catégorie de tiers (fournisseur, prestataire, consultant, partenaire, organisme public…). */
class ThirdPartyCategory extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function thirdParties(): BelongsToMany
    {
        return $this->belongsToMany(ThirdParty::class, 'third_party_category_links', 'third_party_category_id', 'third_party_id')->withTimestamps();
    }
}
