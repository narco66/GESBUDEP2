<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetAllocation extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['budget_line_id', 'original_amount', 'revised_amount', 'status'];

    protected function casts(): array
    {
        return [
            'original_amount' => 'decimal:4',
            'revised_amount' => 'decimal:4',
        ];
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }
}
