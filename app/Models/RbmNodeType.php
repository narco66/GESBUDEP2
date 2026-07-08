<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RbmNodeType extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'level_no', 'allowed_parent_types', 'is_active'];

    protected function casts(): array
    {
        return [
            'level_no' => 'integer',
            'allowed_parent_types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function nodes(): HasMany
    {
        return $this->hasMany(RbmNode::class, 'node_type_id');
    }
}
