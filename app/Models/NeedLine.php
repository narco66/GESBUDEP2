<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class NeedLine extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'need_id', 'budget_line_id', 'item_type', 'unit_of_measure', 'description',
        'quantity', 'unit_price', 'estimated_amount', 'requested_date', 'specifications',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'estimated_amount' => 'decimal:4',
            'requested_date' => 'date',
        ];
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(Need::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }
}
