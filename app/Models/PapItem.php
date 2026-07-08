<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PapItem extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'pap_version_id', 'rbm_node_id', 'organization_unit_id', 'responsible_user_id',
        'start_date', 'end_date', 'planned_cost', 'actual_cost', 'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'planned_cost' => 'decimal:4',
            'actual_cost' => 'decimal:4',
        ];
    }

    public function papVersion(): BelongsTo
    {
        return $this->belongsTo(PapVersion::class);
    }

    public function rbmNode(): BelongsTo
    {
        return $this->belongsTo(RbmNode::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }
}
