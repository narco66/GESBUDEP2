<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusHistory extends Model
{
    protected $fillable = [
        'entity_type', 'entity_id', 'old_status', 'new_status', 'changed_by', 'changed_at', 'reason',
    ];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
