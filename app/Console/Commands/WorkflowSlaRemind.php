<?php

namespace App\Console\Commands;

use App\Models\WorkflowInstance;
use App\Notifications\WorkflowPendingNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class WorkflowSlaRemind extends Command
{
    protected $signature = 'workflow:sla-remind';

    protected $description = 'Rappelle les validations en attente dont le SLA est dépassé';

    public function handle(): int
    {
        $instances = WorkflowInstance::query()
            ->where('status', 'in_progress')
            ->with(['currentStep', 'model.steps'])
            ->get();

        $count = 0;
        foreach ($instances as $instance) {
            $step = $instance->currentStep;
            if (! $step?->sla_hours) {
                continue;
            }

            $lastAction = $instance->actions()->latest('acted_at')->first();
            $since = $lastAction?->acted_at ?? $instance->started_at;
            if (! $since || $since->addHours($step->sla_hours)->isFuture()) {
                continue;
            }

            Notification::send(
                \App\Models\User::query()->where('status', 'active')->permission('needs.validate')->get(),
                new WorkflowPendingNotification($instance, "SLA dépassé — action requise sur {$instance->entity_type}.")
            );
            $count++;
        }

        $this->info("{$count} rappel(s) SLA envoyé(s).");

        return self::SUCCESS;
    }
}
