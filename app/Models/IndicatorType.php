<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndicatorType extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'aggregation_method', 'direction'];
}
