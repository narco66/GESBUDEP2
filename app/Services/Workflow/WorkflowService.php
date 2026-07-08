<?php

namespace App\Services\Workflow;

use App\Models\Exercise;
use App\Models\WorkflowAction;
use App\Models\WorkflowInstance;
use App\Models\WorkflowModel;
use App\Models\WorkflowStep;
use App\Notifications\WorkflowPendingNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

class WorkflowService
{
    public function findModel(string $code): ?WorkflowModel
    {
        return WorkflowModel::query()
            ->where('code', $code)
            ->where('status', 'active')
            ->with('steps')
            ->first();
    }

    public function start(Model $entity, string $workflowCode): WorkflowInstance
    {
        $model = $this->findModel($workflowCode);
        if (! $model) {
            throw new \RuntimeException("Modèle workflow {$workflowCode} introuvable.");
        }

        $firstStep = $model->steps->first();
        $exerciseId = $entity->getAttribute('exercise_id') ?? Exercise::current()?->id;

        return WorkflowInstance::query()->create([
            'model_id' => $model->id,
            'exercise_id' => $exerciseId,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'current_step_id' => $firstStep?->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);
    }

    public function findInstance(Model $entity): ?WorkflowInstance
    {
        return WorkflowInstance::query()
            ->where('entity_type', class_basename($entity))
            ->where('entity_id', $entity->getKey())
            ->whereIn('status', ['in_progress', 'completed'])
            ->with(['model.steps', 'currentStep', 'actions.step', 'actions.actor'])
            ->latest()
            ->first();
    }

    public function findOrStart(Model $entity, string $workflowCode): WorkflowInstance
    {
        return $this->findInstance($entity) ?? $this->start($entity, $workflowCode);
    }

    public function recordAction(
        WorkflowInstance $instance,
        string $action,
        ?string $stepCode = null,
        ?string $comment = null,
    ): WorkflowAction {
        $user = Auth::user();
        $step = $stepCode
            ? $instance->model->steps->firstWhere('code', $stepCode)
            : $instance->currentStep;

        $workflowAction = WorkflowAction::query()->create([
            'instance_id' => $instance->id,
            'step_id' => $step?->id,
            'action' => $action,
            'actor_id' => $user?->id,
            'role_id' => $user?->roles()->first()?->id,
            'comment' => $comment,
            'acted_at' => now(),
        ]);

        if ($stepCode) {
            $nextStep = $instance->model->steps
                ->where('step_order', '>', $step?->step_order ?? 0)
                ->sortBy('step_order')
                ->first();

            $instance->update([
                'current_step_id' => $nextStep?->id ?? $step?->id,
                'status' => $nextStep ? 'in_progress' : 'completed',
                'ended_at' => $nextStep ? null : now(),
            ]);
        }

        return $workflowAction;
    }

    /** @return Collection<int, array{step: WorkflowStep, status: string, acted_at: ?\Illuminate\Support\Carbon, actor: ?string}> */
    public function timeline(Model $entity): Collection
    {
        $instance = $this->findInstance($entity);
        if (! $instance) {
            return collect();
        }

        $actionsByStep = $instance->actions->keyBy('step_id');

        return $instance->model->steps->map(function (WorkflowStep $step) use ($instance, $actionsByStep) {
            $action = $actionsByStep->get($step->id);
            $currentOrder = $instance->currentStep?->step_order ?? 0;

            $status = 'pending';
            if ($action) {
                $status = 'completed';
            } elseif ($step->step_order === $currentOrder && $instance->status === 'in_progress') {
                $status = 'current';
            }

            return [
                'step' => $step,
                'status' => $status,
                'acted_at' => $action?->acted_at,
                'actor' => $action?->actor?->display_name,
                'action' => $action?->action,
            ];
        });
    }

    public function notifyPending(WorkflowInstance $instance, string $message, ?string $permission = null): void
    {
        $query = \App\Models\User::query()->where('status', 'active');

        if ($permission) {
            $query->permission($permission);
        }

        Notification::send(
            $query->get(),
            new WorkflowPendingNotification($instance, $message)
        );
    }

    /** @param  iterable<int, \App\Models\User>  $users */
    public function notifyUsers(iterable $users, WorkflowInstance $instance, string $message): void
    {
        $collection = $users instanceof Collection ? $users : collect($users);
        if ($collection->isEmpty()) {
            return;
        }

        Notification::send($collection, new WorkflowPendingNotification($instance, $message));
    }
}
