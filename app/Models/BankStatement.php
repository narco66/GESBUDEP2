<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Relevé bancaire persisté (Lot 5), support auditable du rapprochement paiement ↔ banque (§17). */
class BankStatement extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'reference', 'exercise_id', 'bank_name', 'account_number', 'currency',
        'period_start', 'period_end', 'opening_balance', 'closing_balance',
        'source', 'status', 'imported_by', 'imported_at', 'reconciled_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'imported_at' => 'datetime',
            'reconciled_at' => 'datetime',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(BankMovement::class);
    }
}
