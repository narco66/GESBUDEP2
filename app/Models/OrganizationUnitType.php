<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class OrganizationUnitType extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'code',
        'label',
        'hierarchy_level',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'hierarchy_level' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
