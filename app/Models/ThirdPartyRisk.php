<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Évaluation datée du niveau de risque d'un tiers (faible → critique). */
class ThirdPartyRisk extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'third_party_id', 'level', 'reason', 'mitigation', 'review_date',
        'evaluated_by', 'evaluated_at', 'is_current',
    ];

    protected function casts(): array
    {
        return ['review_date' => 'date', 'evaluated_at' => 'datetime', 'is_current' => 'boolean'];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }
}
