<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NomenclatureVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id',
        'dimension_id',
        'version_no',
        'status',
        'effective_from',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'effective_from' => 'date',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(NomenclatureDimension::class, 'dimension_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NomenclatureItem::class, 'version_id');
    }
}
