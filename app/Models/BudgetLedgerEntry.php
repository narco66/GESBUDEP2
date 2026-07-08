<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetLedgerEntry extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id', 'budget_line_id', 'entry_type', 'business_date',
        'debit', 'credit', 'source_type', 'source_id', 'reference', 'reversal_of_id',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'debit' => 'decimal:4',
            'credit' => 'decimal:4',
        ];
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
