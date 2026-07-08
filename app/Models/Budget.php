<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Budget extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['exercise_id', 'code', 'label', 'status', 'current_version_id'];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(BudgetVersion::class);
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(BudgetVersion::class, 'current_version_id');
    }
}
