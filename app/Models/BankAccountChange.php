<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace d'une modification de coordonnées bancaires d'un tiers (workflow renforcé) : demande →
 * contrôle indépendant → validation, avec ancienne/nouvelle valeur, justificatif et date d'effet.
 */
class BankAccountChange extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'third_party_id', 'third_party_bank_account_id', 'field', 'old_value', 'new_value',
        'justification', 'status', 'requested_by', 'requested_at', 'approved_by', 'approved_at',
        'effective_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'effective_date' => 'date',
        ];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyBankAccount::class, 'third_party_bank_account_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
