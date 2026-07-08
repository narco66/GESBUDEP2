<?php

namespace App\Livewire\Monitoring;

use App\Models\Need;
use App\Services\Monitoring\ExpenditureChainMonitoringService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Module « Suivi » — Lot 2. Fiche de suivi d'un DOSSIER : chronologie complète de la chaîne de la
 * dépense (§5.6) avec date, acteur, statut, montant, durée, pièces et anomalies par étape, et
 * drill-down vers chaque écran d'origine. Accès contrôlé par périmètre (anti-IDOR).
 */
#[Layout('layouts.app')]
#[Title('Chronologie du dossier — GESBUDEP')]
class DossierTimeline extends Component
{
    public Need $need;

    public function mount(Need $need, OrganizationScopeService $scope): void
    {
        $this->authorize('monitoring.view');

        // Anti-IDOR : le dossier doit relever du périmètre de l'utilisateur.
        abort_unless($scope->scopeNeeds(Need::query()->whereKey($need->id))->exists(), 403);

        $this->need = $need;
    }

    public function render(ExpenditureChainMonitoringService $monitoring)
    {
        return view('livewire.monitoring.dossier-timeline', [
            'timeline' => $monitoring->dossierTimeline($this->need),
            'summary' => $monitoring->dossierSummary($this->need),
        ]);
    }
}
