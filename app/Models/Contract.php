<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'third_party_id', 'reference', 'title', 'contract_type',
        'signed_at', 'start_date', 'end_date', 'amount', 'currency_id', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'date',
            'start_date' => 'date',
            'end_date' => 'date',
            'amount' => 'decimal:4',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function commitments(): HasMany
    {
        return $this->hasMany(Commitment::class);
    }
}
