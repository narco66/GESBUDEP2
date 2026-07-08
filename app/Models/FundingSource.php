<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FundingSource extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id',
        'code',
        'label',
        'type',
        'currency_id',
        'planned_amount',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'planned_amount' => 'decimal:4',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
