<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowStep extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'model_id', 'code', 'label', 'step_order', 'step_type', 'role_id', 'condition_json', 'sla_hours',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'condition_json' => 'array',
            'sla_hours' => 'integer',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(WorkflowModel::class, 'model_id');
    }
}
