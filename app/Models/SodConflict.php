<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class SodConflict extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'role_a_id', 'role_b_id', 'conflict_level', 'condition_json', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'condition_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
