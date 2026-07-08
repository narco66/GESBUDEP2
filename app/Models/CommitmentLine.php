<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CommitmentLine extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'commitment_id', 'need_line_id', 'budget_line_id', 'description', 'amount', 'status',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function needLine(): BelongsTo
    {
        return $this->belongsTo(NeedLine::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function creditReservation(): HasOne
    {
        return $this->hasOne(CreditReservation::class);
    }
}
