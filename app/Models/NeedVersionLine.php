<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/** Ligne figée d'un snapshot de version d'Expression de besoins (Lot 1). Immuable (write-once). */
class NeedVersionLine extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'need_version_id', 'description', 'item_type', 'unit_of_measure',
        'quantity', 'unit_price', 'amount', 'budget_line_id', 'specifications',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'amount' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Une ligne de version est immuable.');
        });
        static::deleting(function () {
            throw new RuntimeException('Une ligne de version ne peut pas être supprimée.');
        });
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(NeedVersion::class, 'need_version_id');
    }
}
