<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Indicator extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'rbm_node_id', 'indicator_type_id', 'unit_id', 'code', 'label',
        'formula', 'baseline_value', 'data_frequency', 'status',
    ];

    protected function casts(): array
    {
        return ['baseline_value' => 'decimal:4'];
    }

    public function rbmNode(): BelongsTo
    {
        return $this->belongsTo(RbmNode::class);
    }

    public function indicatorType(): BelongsTo
    {
        return $this->belongsTo(IndicatorType::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class, 'unit_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(IndicatorValue::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(IndicatorTarget::class);
    }
}
