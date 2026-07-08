<?php

namespace App\Livewire\Administration;

use App\Models\StatusHistory;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Historique des statuts — GESBUDEP')]
class StatusHistoryIndex extends Component
{
    use WithPagination;

    public string $entityFilter = '';

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function render()
    {
        $query = StatusHistory::query()->with('changedByUser')->latest('changed_at');

        if ($this->entityFilter) {
            $query->where('entity_type', $this->entityFilter);
        }

        return view('livewire.administration.status-history-index', [
            'histories' => $query->paginate(25),
        ]);
    }
}
