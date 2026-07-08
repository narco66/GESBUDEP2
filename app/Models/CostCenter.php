<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Centre de coût rattaché à une structure (Lot 2) — entité, remplaçant la simple chaîne sur les unités. */
class CostCenter extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'organization_unit_id', 'funding_source_id', 'status'];

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function fundingSource(): BelongsTo
    {
        return $this->belongsTo(FundingSource::class);
    }
}
