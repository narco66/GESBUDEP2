<?php

namespace App\Livewire\Monitoring;

use App\Enums\DifferenceStatus;
use App\Enums\ReconciliationType;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Services\Monitoring\AccountingReconciliationService;
use App\Services\Monitoring\BankStatementReconciliationService;
use App\Services\Monitoring\BudgetReconciliationService;
use App\Services\Monitoring\ReconciliationService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Module « Rapprochement » — Lot 4. Écran de rapprochement des étapes de la chaîne : lance le moteur
 * (calcul depuis les sources) et liste les ÉCARTS persistés (filtrables par type/statut/gravité),
 * dans le périmètre de l'utilisateur (anti-IDOR).
 */
#[Layout('layouts.app')]
#[Title('Rapprochements — GESBUDEP')]
class ReconciliationIndex extends Component
{
    use WithPagination;

    #[Url]
    public string $typeFilter = '';

    #[Url]
    public string $statusFilter = '';

    #[Url]
    public string $severityFilter = '';

    public function mount(): void
    {
        $this->authorize('reconciliation.view');
    }

    public function run(
        ReconciliationService $chain,
        AccountingReconciliationService $accounting,
        BudgetReconciliationService $budget,
        BankStatementReconciliationService $bank,
    ): void {
        $this->authorize('reconciliation.create');
        $exercise = Exercise::current();

        // Rapprochements de la chaîne, comptable, budgétaire/PAP et bancaire (relevés importés).
        $total = array_sum($chain->runAll($exercise));
        $total += count($accounting->paymentAccounting($exercise));
        $total += array_sum($budget->run($exercise));
        $bank->reconcileAll($exercise);

        session()->flash('success', $total > 0
            ? "{$total} nouvel(s) écart(s) détecté(s) et enregistré(s)."
            : 'Rapprochement exécuté : aucun nouvel écart détecté.');
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (str_ends_with($property, 'Filter')) {
            $this->resetPage();
        }
    }

    public function render(OrganizationScopeService $scope)
    {
        $query = $scope->scopeMonitoring(ReconciliationDifference::query())
            ->when($this->typeFilter !== '', fn ($q) => $q->where('reconciliation_type', $this->typeFilter))
            ->when($this->statusFilter !== '', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->severityFilter !== '', fn ($q) => $q->where('severity', $this->severityFilter));

        $differences = $query->orderByDesc('detected_at')->paginate(20);

        $openCount = $scope->scopeMonitoring(ReconciliationDifference::query())
            ->whereIn('status', DifferenceStatus::OPEN)->count();

        return view('livewire.monitoring.reconciliation-index', [
            'differences' => $differences,
            'openCount' => $openCount,
            'types' => ReconciliationType::cases(),
        ]);
    }
}
