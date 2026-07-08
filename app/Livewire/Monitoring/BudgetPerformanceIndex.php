<?php

namespace App\Livewire\Monitoring;

use App\Models\Exercise;
use App\Services\Monitoring\BudgetMonitoringService;
use App\Services\Monitoring\DelayMonitoringService;
use App\Services\Monitoring\PapMonitoringService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Module « Suivi » — Lot 3. Écran consolidé de suivi BUDGÉTAIRE, PAP/PERFORMANCE et DÉLAIS pour
 * l'exercice courant : restes et taux d'exécution (§6), exécution physique/financière et taux de
 * réalisation des indicateurs (§7), délais moyens et dossiers en dépassement (§8). Lecture seule,
 * tout calculé côté serveur.
 */
#[Layout('layouts.app')]
#[Title('Suivi budgétaire & performance — GESBUDEP')]
class BudgetPerformanceIndex extends Component
{
    public string $tab = 'budget';

    public function mount(): void
    {
        $this->authorize('monitoring.view');
    }

    public function render(BudgetMonitoringService $budget, PapMonitoringService $pap, DelayMonitoringService $delays)
    {
        $exercise = Exercise::current();

        return view('livewire.monitoring.budget-performance-index', [
            'exercise' => $exercise,
            'situation' => $budget->situation($exercise),
            'papExecution' => $pap->execution($exercise),
            'indicators' => $pap->indicatorsOverview($exercise),
            'incoherences' => $pap->incoherences($exercise),
            'delays' => $delays->averageDelays($exercise?->id),
            'overdue' => $delays->overdue(30),
        ]);
    }
}
