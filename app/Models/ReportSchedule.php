<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportSchedule extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id', 'report_code', 'frequency', 'format',
        'next_run_at', 'parameters', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'next_run_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
