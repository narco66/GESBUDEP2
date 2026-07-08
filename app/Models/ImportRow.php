<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportRow extends Model
{
    protected $fillable = [
        'import_job_id',
        'row_no',
        'raw_data',
        'normalized_data',
        'status',
        'target_type',
        'target_id',
    ];

    protected function casts(): array
    {
        return [
            'row_no' => 'integer',
            'raw_data' => 'array',
            'normalized_data' => 'array',
        ];
    }

    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class);
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }
}
