<?php

namespace App\Livewire\Monitoring;

use App\Enums\AnomalyStatus;
use App\Models\Alert;
use App\Models\Anomaly;
use App\Models\CorrectiveActionPlan;
use App\Models\Exercise;
use App\Services\Monitoring\AlertService;
use App\Services\Monitoring\AnomalyDetectionService;
use App\Services\Monitoring\AnomalyService;
use App\Services\Monitoring\CorrectiveActionService;
use App\Services\Security\OrganizationScopeService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Module « Anomalies » — Lot 6. Écran consolidé : anomalies (cycle de vie), alertes (acquittement/
 * résolution) et plans d'action correctifs. Bouton « Détecter » (escalade des écarts + conditions
 * d'alerte). Périmètre anti-IDOR sur toutes les listes.
 */
#[Layout('layouts.app')]
#[Title('Anomalies, alertes & plans — GESBUDEP')]
class AnomaliesIndex extends Component
{
    use InteractsWithModalFeedback;

    public string $tab = 'anomalies';

    public bool $showPlanModal = false;

    public string $planTitle = '';

    public string $planPriority = 'medium';

    public function mount(): void
    {
        $this->authorize('monitoring.view');
    }

    public function detect(AnomalyDetectionService $detection, AlertService $alerts): void
    {
        $this->authorize('anomaly.resolve');
        $exercise = Exercise::current();
        $anomalies = $detection->scan($exercise);
        $raised = $alerts->detect($exercise);
        session()->flash('success', "{$anomalies} anomalie(s) et {$raised} alerte(s) détectées.");
    }

    public function assignToMe(string $id, AnomalyService $service): void
    {
        $this->authorize('anomaly.assign');
        $service->assign($this->findAnomaly($id), auth()->id(), auth()->id());
    }

    public function resolveAnomaly(string $id, AnomalyService $service): void
    {
        $this->authorize('anomaly.resolve');
        $anomaly = $this->findAnomaly($id);
        $service->validate($anomaly, auth()->id());
        $service->close($anomaly->refresh(), auth()->id(), 'Résolue depuis le tableau de suivi.');
        session()->flash('success', 'Anomalie résolue et clôturée.');
    }

    public function acknowledgeAlert(string $id, AlertService $service): void
    {
        $this->authorize('anomaly.resolve');
        $service->acknowledge(Alert::query()->findOrFail($id), auth()->id());
    }

    public function resolveAlert(string $id, AlertService $service): void
    {
        $this->authorize('anomaly.resolve');
        $service->resolve(Alert::query()->findOrFail($id), auth()->id());
    }

    public function openPlanModal(): void
    {
        $this->authorize('action-plan.manage');
        $this->clearModalFeedback();
        $this->reset(['planTitle', 'planPriority']);
        $this->planPriority = 'medium';
        $this->showPlanModal = true;
    }

    public function createPlan(CorrectiveActionService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('action-plan.manage');
            $this->validate([
                'planTitle' => 'required|string|min:3|max:255',
                'planPriority' => 'required|in:low,medium,high,critical',
            ]);
            $service->createPlan([
                'title' => $this->planTitle, 'priority' => $this->planPriority, 'exercise_id' => Exercise::current()?->id,
            ], null, auth()->id());
        }, 'Enregistrement créé avec succès.', 'showPlanModal', function () {
            $this->reset(['planTitle', 'planPriority']);
            $this->planPriority = 'medium';
        });
    }

    public function verifyPlan(string $id, CorrectiveActionService $service): void
    {
        $this->authorize('action-plan.manage');
        $service->verify(CorrectiveActionPlan::query()->findOrFail($id), auth()->id());
    }

    public function closePlan(string $id, CorrectiveActionService $service): void
    {
        $this->authorize('action-plan.manage');
        $service->close(CorrectiveActionPlan::query()->findOrFail($id), 'Clôturé depuis le tableau de suivi.');
    }

    private function findAnomaly(string $id): Anomaly
    {
        return Anomaly::query()->findOrFail($id);
    }

    public function render(OrganizationScopeService $scope)
    {
        return view('livewire.monitoring.anomalies-index', [
            'anomalies' => $scope->scopeMonitoring(Anomaly::query())->orderByDesc('detected_at')->limit(50)->get(),
            'alerts' => $scope->scopeMonitoring(Alert::query())->orderByDesc('raised_at')->limit(50)->get(),
            'plans' => $scope->scopeMonitoring(CorrectiveActionPlan::query())->orderByDesc('created_at')->limit(50)->get(),
            'openAnomalies' => $scope->scopeMonitoring(Anomaly::query())->whereIn('status', AnomalyStatus::OPEN)->count(),
            'openAlerts' => $scope->scopeMonitoring(Alert::query())->whereNotIn('status', ['resolved', 'closed'])->count(),
        ]);
    }
}
