<?php

namespace App\Services\Workflow;

use App\Models\User;
use App\Services\Security\AccessDecisionService;
use Illuminate\Database\Eloquent\Model;

class WorkflowCoordinator
{
    public function __construct(
        private readonly WorkflowService $workflow,
        private readonly StatusHistoryService $statusHistory,
        private readonly SodService $sod,
        private readonly AccessDecisionService $access,
    ) {}

    public function transition(
        Model $entity,
        string $workflowCode,
        ?string $oldStatus,
        string $newStatus,
        string $action,
        ?string $stepCode = null,
        ?string $permission = null,
        ?string $notifyPermission = null,
        ?string $comment = null,
    ): void {
        if ($permission && ($user = auth()->user()) instanceof User) {
            $this->sod->assertCanPerform($user, $permission);
            // Lot 7 : trace la décision d'accès composite (permission effective + incompatibilité +
            // périmètre) au journal authorization_logs, sans altérer le comportement (le blocage reste
            // assuré par la SoD ci-dessus).
            $this->access->decide($user, $permission, ['entity' => $entity, 'log' => true]);
        }

        if ($oldStatus !== $newStatus) {
            $this->statusHistory->record($entity, $oldStatus, $newStatus, $comment);
        }

        $model = $this->workflow->findModel($workflowCode);
        if (! $model) {
            return;
        }

        $instance = $this->workflow->findInstance($entity) ?? $this->workflow->start($entity, $workflowCode);
        $this->workflow->recordAction($instance, $action, $stepCode, $comment);

        if ($notifyPermission && $instance->status === 'in_progress') {
            $ref = $entity->getAttribute('reference') ?? $entity->getKey();
            $this->workflow->notifyPending(
                $instance->fresh(),
                "Action « {$action} » requise sur {$ref}.",
                $notifyPermission
            );
        }
    }
}
