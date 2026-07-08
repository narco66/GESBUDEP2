<?php

namespace App\Livewire\Administration;

use App\Models\IntegrationLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Journal d\'intégrations — GESBUDEP')]
class IntegrationLogsIndex extends Component
{
    use WithPagination;

    public string $providerFilter = '';

    public string $statusFilter = '';

    public function mount(): void
    {
        $this->authorize('integrations.view');
    }

    public function render()
    {
        $query = IntegrationLog::query()->latest();

        if ($this->providerFilter) {
            $query->where('provider', $this->providerFilter);
        }

        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.administration.integration-logs-index', [
            'logs' => $query->paginate(20),
        ]);
    }
}
