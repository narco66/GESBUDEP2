<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetMovement extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id', 'movement_type', 'reference', 'source_line_id', 'target_line_id',
        'amount', 'effective_date', 'status', 'reason', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'effective_date' => 'date',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function sourceLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'source_line_id');
    }

    public function targetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'target_line_id');
    }
}
