<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Signataire bancaire habilité (référentiel daté) : autorise un utilisateur à signer des ordres
 * bancaires sur un compte payeur (ou tous), dans la limite d'un plafond et d'une période, avec
 * éventuelle co-signature obligatoire. Contrôlé à la signature d'un lot.
 */
class BankSignatory extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'reference', 'user_id', 'payer_account_id', 'ceiling', 'currency_id',
        'valid_from', 'valid_until', 'requires_cosign', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ceiling' => 'decimal:4',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'requires_cosign' => 'boolean',
        ];
    }

    public function scopeActiveOn(Builder $query, string $day): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('valid_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payerAccount(): BelongsTo
    {
        return $this->belongsTo(PayerAccount::class);
    }
}
