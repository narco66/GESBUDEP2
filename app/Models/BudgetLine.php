<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BudgetLine extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'budget_version_id', 'organization_unit_id', 'pap_item_id', 'funding_source_id',
        'economic_item_id', 'functional_item_id', 'program_item_id', 'code', 'label', 'currency_id',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'budget_version_id');
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function fundingSource(): BelongsTo
    {
        return $this->belongsTo(FundingSource::class);
    }

    public function economicItem(): BelongsTo
    {
        return $this->belongsTo(NomenclatureItem::class, 'economic_item_id');
    }

    public function papItem(): BelongsTo
    {
        return $this->belongsTo(PapItem::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(BudgetAllocation::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(BudgetLedgerEntry::class);
    }

    public function creditReservations(): HasMany
    {
        return $this->hasMany(CreditReservation::class);
    }
}
