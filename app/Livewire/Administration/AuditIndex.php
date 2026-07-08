<?php

namespace App\Livewire\Administration;

use App\Models\AuditLog;
use App\Models\Exercise;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Journal d\'audit — GESBUDEP')]
class AuditIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $actionFilter = '';

    public string $entityFilter = '';

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function render()
    {
        $exercise = Exercise::current();

        $query = AuditLog::query()->with('user')->latest('occurred_at');

        if ($exercise) {
            $query->where('exercise_id', $exercise->id);
        }

        if ($this->actionFilter) {
            $query->where('action', $this->actionFilter);
        }

        if ($this->entityFilter) {
            $query->where('entity_type', $this->entityFilter);
        }

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('entity_type', 'like', "%{$this->search}%")
                    ->orWhere('entity_id', 'like', "%{$this->search}%")
                    ->orWhere('action', 'like', "%{$this->search}%");
            });
        }

        return view('livewire.administration.audit-index', [
            'logs' => $query->paginate(20),
            'exercise' => $exercise,
        ]);
    }
}
