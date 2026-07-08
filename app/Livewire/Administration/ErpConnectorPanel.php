<?php

namespace App\Livewire\Administration;

use App\Services\Integration\ErpSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Connecteur ERP — GESBUDEP')]
class ErpConnectorPanel extends Component
{
    public ?array $lastPartners = null;

    public ?array $lastPayments = null;

    public function mount(): void
    {
        $this->authorize('erp.manage');
    }

    public function syncPartners(ErpSyncService $service): void
    {
        $this->lastPartners = $service->importPartners();
        session()->flash('success', "Tiers synchronisés : {$this->lastPartners['imported']} importés.");
    }

    public function exportPayments(ErpSyncService $service): void
    {
        $this->lastPayments = $service->exportPayments();
        session()->flash('success', "Paiements exportés : {$this->lastPayments['exported']} envoyés à l'ERP.");
    }

    public function syncAll(ErpSyncService $service): void
    {
        $result = $service->syncAll();
        $this->lastPartners = $result['partners'];
        $this->lastPayments = $result['payments'];
        session()->flash('success', 'Synchronisation ERP complète.');
    }

    public function render()
    {
        return view('livewire.administration.erp-connector-panel', [
            'driver' => config('erp.driver'),
            'provider' => config('erp.provider'),
        ]);
    }
}
