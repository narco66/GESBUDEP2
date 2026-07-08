<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Compte payeur de la Commission (banque / caisse / projet / partenaire) depuis lequel s'exécutent les
 * décaissements. Distinct des comptes des tiers bénéficiaires. Porte les soldes comptable et disponible
 * (trésorerie), la devise, la source de financement et le plafond par décaissement.
 */
class PayerAccount extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'reference', 'label', 'account_type', 'bank_name', 'account_number',
        'currency_id', 'funding_source_id', 'book_balance', 'available_balance', 'ceiling_per_payment',
        'status', 'is_default', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'book_balance' => 'decimal:4',
            'available_balance' => 'decimal:4',
            'ceiling_per_payment' => 'decimal:4',
            'is_default' => 'boolean',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function fundingSource(): BelongsTo
    {
        return $this->belongsTo(FundingSource::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
