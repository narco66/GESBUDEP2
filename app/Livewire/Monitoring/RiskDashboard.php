<?php

namespace App\Livewire\Monitoring;

use App\Models\Exercise;
use App\Services\Monitoring\RiskDashboardService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Module « Reporting/Tableaux de bord » — Lot 7. Tableau de bord DES RISQUES (§28.6) : anomalies
 * critiques, écarts non résolus, alertes actives, doubles paiements potentiels, dossiers bloqués et
 * dépassements budgétaires, avec navigation vers les écrans sources. Périmètre anti-IDOR.
 */
#[Layout('layouts.app')]
#[Title('Tableau de bord des risques — GESBUDEP')]
class RiskDashboard extends Component
{
    public function mount(): void
    {
        $this->authorize('monitoring.view');
    }

    public function render(RiskDashboardService $risks)
    {
        $exercise = Exercise::current();

        return view('livewire.monitoring.risk-dashboard', [
            'exercise' => $exercise,
            'overview' => $risks->overview($exercise),
            'topRisks' => $risks->topRisks($exercise, 12),
        ]);
    }
}
