<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RbmVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['exercise_id', 'version_no', 'status', 'effective_from', 'approved_by'];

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

    public function nodes(): HasMany
    {
        return $this->hasMany(RbmNode::class, 'version_id');
    }
}
