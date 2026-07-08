<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PapVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'pap_id', 'rbm_version_id', 'version_no', 'status', 'approved_at', 'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function pap(): BelongsTo
    {
        return $this->belongsTo(AnnualPerformancePlan::class, 'pap_id');
    }

    public function rbmVersion(): BelongsTo
    {
        return $this->belongsTo(RbmVersion::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PapItem::class);
    }
}
