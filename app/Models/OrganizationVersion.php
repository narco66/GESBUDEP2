<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id',
        'version_no',
        'status',
        'effective_from',
        'effective_to',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(OrganizationUnit::class, 'version_id');
    }
}
