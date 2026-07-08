<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Acte de délégation d'ordonnateur (référentiel daté) : autorise un délégataire (et éventuellement
 * son suppléant) à signer des mandats, dans les limites d'un plafond, d'une période de validité et
 * d'un périmètre de structures. Contrôlé à la signature du mandat (voir PaymentMandateService).
 */
class OrdonnateurDelegation extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'reference', 'user_id', 'deputy_user_id', 'organization_unit_id',
        'ceiling_amount', 'currency_id', 'decision_reference',
        'valid_from', 'valid_until', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ceiling_amount' => 'decimal:4',
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    /** Délégations actives à une date donnée (statut actif + période de validité couvrante). */
    public function scopeActiveOn(Builder $query, string $day): Builder
    {
        return $query->where('status', 'active')
            ->whereDate('valid_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day));
    }

    /** Le signataire autorisé : le délégataire OU son suppléant. */
    public function authorizes(string $userId): bool
    {
        return $this->user_id === $userId || $this->deputy_user_id === $userId;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function deputy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deputy_user_id');
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
