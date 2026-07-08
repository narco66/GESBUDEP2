<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Incompatibilité entre deux rôles ou deux filières (Lot 6). Portée d'application configurable via
 * `applies_to` (cumul, délégation, intérim, signature, ou tout).
 */
class RoleIncompatibility extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'kind', 'ref_a', 'ref_b', 'incompatibility_type', 'applies_to', 'reason', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<RoleIncompatibility>  $query */
    public function scopeActiveIn(Builder $query, string $context): Builder
    {
        return $query->where('is_active', true)->whereIn('applies_to', ['all', $context]);
    }
}
