<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'code',
        'label',
        'minor_units',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'minor_units' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
