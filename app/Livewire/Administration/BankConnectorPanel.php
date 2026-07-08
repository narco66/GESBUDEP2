<?php

namespace App\Livewire\Administration;

use App\Services\Integration\BankConnectorFactory;
use App\Services\Integration\BankSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Connecteur bancaire — GESBUDEP')]
class BankConnectorPanel extends Component
{
    public ?array $lastSync = null;

    public function mount(): void
    {
        $this->authorize('bank.connector.manage');
    }

    public function sync(BankSyncService $service): void
    {
        $this->lastSync = $service->sync();
        session()->flash('success', "Sync terminée : {$this->lastSync['matched']} rapproché(s).");
    }

    public function render(BankConnectorFactory $factory)
    {
        $connector = $factory->make();

        return view('livewire.administration.bank-connector-panel', [
            'connector' => $connector,
            'driver' => config('bank.driver'),
            'provider' => config('bank.provider'),
        ]);
    }
}
