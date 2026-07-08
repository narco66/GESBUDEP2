<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NomenclatureDimension extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'code',
        'label',
        'hierarchy_enabled',
        'exercise_specific',
    ];

    protected function casts(): array
    {
        return [
            'hierarchy_enabled' => 'boolean',
            'exercise_specific' => 'boolean',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(NomenclatureVersion::class, 'dimension_id');
    }
}
