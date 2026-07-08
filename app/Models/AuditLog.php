<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'occurred_at', 'user_id', 'role_id', 'action', 'entity_type', 'entity_id',
        'exercise_id', 'before_data', 'after_data', 'ip', 'correlation_id', 'hash_chain',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'before_data' => 'array',
            'after_data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
