<?php

namespace App\Services\Monitoring;

use App\Enums\ActionPlanStatus;
use App\Models\Alert;
use App\Models\Anomaly;
use App\Models\CorrectiveAction;
use App\Models\CorrectiveActionPlan;
use App\Models\ReconciliationDifference;
use Illuminate\Database\Eloquent\Model;

/**
 * Module « Plans d'action » — Lot 6 (§26). Crée des PLANS D'ACTION CORRECTIFS à partir d'une anomalie,
 * d'un écart, d'une alerte (ou manuellement), leur rattache des actions, met à jour l'avancement à
 * partir des actions, et gère le cycle de vie (planifié → en cours → réalisé → vérifié → clôturé).
 */
class CorrectiveActionService
{
    /**
     * Crée un plan, éventuellement rattaché à une source (anomalie/écart/alerte).
     *
     * @param  array<string, mixed>  $data
     */
    public function createPlan(array $data, ?Model $source = null, ?string $userId = null): CorrectiveActionPlan
    {
        if ($source) {
            $data['origin'] = $this->originFor($source);
            $data['source_type'] = class_basename($source);
            $data['source_id'] = $source->id;
            $data['organization_unit_id'] ??= $source->organization_unit_id ?? null;
            $data['exercise_id'] ??= $source->exercise_id ?? null;
        }

        return CorrectiveActionPlan::query()->create(array_merge([
            'reference' => $this->nextReference((int) now()->format('Y')),
            'origin' => 'manual',
            'priority' => 'medium',
            'status' => 'to_plan',
            'progress' => 0,
            'created_by' => $userId ?? auth()->id(),
        ], $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addAction(CorrectiveActionPlan $plan, array $data): CorrectiveAction
    {
        $action = $plan->actions()->create(array_merge([
            'status' => 'planned',
            'priority' => 'medium',
            'progress' => 0,
        ], $data));

        if ($plan->status === ActionPlanStatus::ToPlan->value) {
            $plan->update(['status' => ActionPlanStatus::Planned->value]);
        }

        $this->refreshProgress($plan);

        return $action;
    }

    /** Recalcule l'avancement du plan à partir de la moyenne d'avancement de ses actions. */
    public function refreshProgress(CorrectiveActionPlan $plan): CorrectiveActionPlan
    {
        $actions = $plan->actions()->get();
        $progress = $actions->isNotEmpty() ? (int) round($actions->avg('progress')) : 0;

        $status = $plan->status;
        if ($actions->isNotEmpty() && $actions->every(fn ($a) => $a->status === ActionPlanStatus::Done->value || $a->status === ActionPlanStatus::Verified->value)) {
            $status = ActionPlanStatus::Done->value;
        } elseif ($progress > 0 && in_array($status, [ActionPlanStatus::ToPlan->value, ActionPlanStatus::Planned->value], true)) {
            $status = ActionPlanStatus::InProgress->value;
        }

        $plan->update(['progress' => $progress, 'status' => $status]);

        return $plan->refresh();
    }

    public function verify(CorrectiveActionPlan $plan, ?string $userId = null): CorrectiveActionPlan
    {
        $plan->update(['status' => ActionPlanStatus::Verified->value, 'validated_by' => $userId ?? auth()->id(), 'validated_at' => now()]);

        return $plan->refresh();
    }

    public function close(CorrectiveActionPlan $plan, ?string $comment = null): CorrectiveActionPlan
    {
        $plan->update(['status' => ActionPlanStatus::Closed->value, 'progress' => 100, 'closure_comment' => $comment]);

        return $plan->refresh();
    }

    private function originFor(Model $source): string
    {
        return match (true) {
            $source instanceof Anomaly => 'anomaly',
            $source instanceof ReconciliationDifference => 'difference',
            $source instanceof Alert => 'alert',
            default => 'manual',
        };
    }

    private function nextReference(int $year): string
    {
        $last = CorrectiveActionPlan::query()->where('reference', 'like', "PAC-{$year}-%")->orderByDesc('reference')->value('reference');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('PAC-%d-%04d', $year, $next);
    }
}
