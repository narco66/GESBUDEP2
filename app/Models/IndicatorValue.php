<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndicatorValue extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'indicator_id', 'exercise_id', 'actual_value', 'recorded_at', 'recorded_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'actual_value' => 'decimal:4',
            'recorded_at' => 'date',
        ];
    }

    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
