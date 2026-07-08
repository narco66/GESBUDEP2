<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeasurementUnit extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'symbol', 'decimals'];

    protected function casts(): array
    {
        return ['decimals' => 'integer'];
    }
}
