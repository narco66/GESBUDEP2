<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

class IntegrationLog extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'provider', 'direction', 'event_type', 'status', 'reference',
        'payload', 'response', 'error_message', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'response' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
