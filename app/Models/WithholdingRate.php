<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/**
 * Taux configurable (taxe / retenue / pénalité) daté et versionné du référentiel de calcul de la
 * liquidation. Résolu par code + date de validité (voir TaxWithholdingService).
 */
class WithholdingRate extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'code', 'label', 'kind', 'rate', 'account_code', 'effective_from', 'effective_to', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }
}
