<?php

namespace App\Livewire\Monitoring;

use App\Enums\NeedStatus;
use App\Models\Need;
use App\Services\Monitoring\ExpenditureChainMonitoringService;
use App\Services\Security\OrganizationScopeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Module « Suivi » — Lot 2. Liste des DOSSIERS de dépense (racinés sur l'expression de besoin) avec
 * recherche, filtre de statut et bandeau de répartition par étape/statut de la chaîne. Périmètre
 * anti-IDOR appliqué (un utilisateur non global ne voit que ses dossiers). Drill-down vers la
 * chronologie complète.
 */
#[Layout('layouts.app')]
#[Title('Suivi des dossiers — GESBUDEP')]
class DossiersIndex extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $statusFilter = '';

    public function mount(): void
    {
        $this->authorize('monitoring.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter']);
        $this->resetPage();
    }

    public function render(OrganizationScopeService $scope, ExpenditureChainMonitoringService $monitoring)
    {
        $query = $scope->scopeNeeds(Need::query())
            ->with(['requester', 'organizationUnit'])
            ->withCount('commitments');

        if ($this->search !== '') {
            $term = '%'.$this->search.'%';
            $query->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('subject', 'like', $term)->orWhere('beneficiary', 'like', $term));
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        $dossiers = $query->orderByDesc('created_at')->paginate(15);

        return view('livewire.monitoring.dossiers-index', [
            'dossiers' => $dossiers,
            'pipeline' => $monitoring->pipelineByStatus($scope->organizationUnitIdsFor()),
            'statuses' => NeedStatus::cases(),
        ]);
    }
}
