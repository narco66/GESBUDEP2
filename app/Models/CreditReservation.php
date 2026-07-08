<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditReservation extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'commitment_line_id', 'budget_line_id', 'reservation_date', 'amount',
        'released_amount', 'status', 'validity_days', 'expires_at', 'closed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reservation_date' => 'date',
            'amount' => 'decimal:4',
            'released_amount' => 'decimal:4',
            'validity_days' => 'integer',
            'expires_at' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    /** Une réservation active dont la date d'expiration est dépassée n'est plus consommable. */
    public function isExpired(): bool
    {
        return $this->status === 'active' && $this->expires_at !== null && $this->expires_at->endOfDay()->isPast();
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function commitmentLine(): BelongsTo
    {
        return $this->belongsTo(CommitmentLine::class);
    }
}
