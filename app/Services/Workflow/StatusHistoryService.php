<?php

namespace App\Services\Workflow;

use App\Models\StatusHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StatusHistoryService
{
    public function record(
        Model $entity,
        ?string $oldStatus,
        string $newStatus,
        ?string $reason = null,
    ): StatusHistory {
        return StatusHistory::query()->create([
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by' => Auth::id(),
            'changed_at' => now(),
            'reason' => $reason,
        ]);
    }
}
