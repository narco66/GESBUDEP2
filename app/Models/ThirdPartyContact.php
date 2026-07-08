<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Contact d'un tiers (plusieurs contacts possibles, un principal). */
class ThirdPartyContact extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = ['third_party_id', 'name', 'function', 'phone', 'email', 'contact_type', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }
}
