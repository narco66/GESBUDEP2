<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Blocage (temporaire/définitif) d'un tiers, décidé par une autorité, avec période et levée. */
class ThirdPartyBlock extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'third_party_id', 'block_type', 'reason', 'authority', 'start_date', 'end_date',
        'status', 'lifted_by', 'lifted_at', 'lift_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'lifted_at' => 'datetime'];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }
}
