<?php

namespace App\Livewire\Budget;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\BudgetMovement;
use App\Models\Exercise;
use App\Services\Budget\BudgetMovementService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Mouvements budgétaires — GESBUDEP')]
class MovementsIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public bool $showModal = false;

    public string $movement_type = 'virement';

    public ?string $source_line_id = null;

    public ?string $target_line_id = null;

    public string $amount = '';

    public string $effective_date = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('budget.view');
        $this->effective_date = now()->toDateString();
    }

    public function openCreate(): void
    {
        $this->authorize('budget.manage');
        $this->clearModalFeedback();
        $this->reset(['source_line_id', 'target_line_id', 'amount', 'reason']);
        $this->movement_type = 'virement';
        $this->effective_date = now()->toDateString();
        $this->showModal = true;
    }

    public function save(BudgetMovementService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('budget.manage');

            $data = $this->validate([
                'movement_type' => 'required|in:virement,transfert,rectification',
                'source_line_id' => 'required|uuid|exists:budget_lines,id',
                'target_line_id' => 'required|uuid|exists:budget_lines,id|different:source_line_id',
                'amount' => 'required|numeric|min:1',
                'effective_date' => 'required|date',
                'reason' => 'nullable|string|max:500',
            ]);

            $service->approveTransfer($data, auth()->id());
        }, 'Enregistrement créé avec succès.', 'showModal');
    }

    public function render()
    {
        $exercise = Exercise::current();

        $movements = $exercise
            ? BudgetMovement::query()
                ->where('exercise_id', $exercise->id)
                ->with(['sourceLine', 'targetLine'])
                ->latest()
                ->paginate(12)
            : collect();

        $budgetLines = collect();
        if ($exercise) {
            $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
            if ($budget?->currentVersion) {
                $budgetLines = BudgetLine::query()
                    ->where('budget_version_id', $budget->currentVersion->id)
                    ->with('allocation')
                    ->orderBy('code')
                    ->get();
            }
        }

        return view('livewire.budget.movements-index', [
            'exercise' => $exercise,
            'movements' => $movements,
            'budgetLines' => $budgetLines,
        ]);
    }
}
