<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportError extends Model
{
    protected $fillable = [
        'import_row_id',
        'field_name',
        'error_code',
        'severity',
        'message',
        'suggested_value',
    ];

    public function importRow(): BelongsTo
    {
        return $this->belongsTo(ImportRow::class);
    }
}
