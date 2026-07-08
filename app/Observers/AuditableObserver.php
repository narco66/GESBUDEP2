<?php

namespace App\Observers;

use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;

class AuditableObserver
{
    public function __construct(private readonly AuditService $audit) {}

    public function created(Model $model): void
    {
        $this->audit->logModelChange('created', $model);
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged()) {
            $before = collect($model->getOriginal())
                ->only(array_keys($model->getChanges()))
                ->all();
            $this->audit->logModelChange('updated', $model, $before);
        }
    }

    public function deleted(Model $model): void
    {
        $this->audit->logModelChange('deleted', $model, $this->snapshot($model));
    }

    /** @return array<string, mixed> */
    private function snapshot(Model $model): array
    {
        return $model->getAttributes();
    }
}
