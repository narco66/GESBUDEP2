<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trace d'une fusion de doublons : fiche principale conservée, fiche absorbée, relations redirigées. */
class ThirdPartyMerge extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'primary_third_party_id', 'merged_third_party_id', 'reason', 'relations_moved',
        'performed_by', 'performed_at',
    ];

    protected function casts(): array
    {
        return ['relations_moved' => 'array', 'performed_at' => 'datetime'];
    }

    public function primary(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class, 'primary_third_party_id');
    }

    public function merged(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class, 'merged_third_party_id');
    }
}
