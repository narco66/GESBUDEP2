<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Trace d'une décision d'accès du moteur composite (Lot 7). Écriture seule (journal). */
class AuthorizationLog extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'user_id', 'permission', 'decision', 'reason', 'detail', 'entity_type', 'entity_id',
        'operation', 'amount', 'funding_source_id', 'organization_unit_id', 'context',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'context' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
