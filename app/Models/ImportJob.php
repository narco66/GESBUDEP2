<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportJob extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'exercise_id',
        'import_type',
        'model_version',
        'file_hash',
        'original_filename',
        'status',
        'total_rows',
        'accepted_rows',
        'rejected_rows',
        'started_by',
        'started_at',
        'completed_at',
        'report_summary',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'accepted_rows' => 'integer',
            'rejected_rows' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
