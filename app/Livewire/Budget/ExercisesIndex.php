<?php

namespace App\Livewire\Budget;

use App\Models\Exercise;
use App\Models\FiscalPeriod;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Exercices budgétaires — GESBUDEP')]
class ExercisesIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $code = '';

    public int $fiscal_year = 2026;

    public string $label = '';

    public string $start_date = '';

    public string $end_date = '';

    public string $status = 'draft';

    public bool $is_current = false;

    public function mount(): void
    {
        $this->authorize('exercises.manage');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->clearModalFeedback();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->clearModalFeedback();
        $exercise = Exercise::query()->findOrFail($id);
        $this->editingId = $exercise->id;
        $this->code = $exercise->code;
        $this->fiscal_year = $exercise->fiscal_year;
        $this->label = $exercise->label;
        $this->start_date = $exercise->start_date->format('Y-m-d');
        $this->end_date = $exercise->end_date->format('Y-m-d');
        $this->status = $exercise->status;
        $this->is_current = $exercise->is_current;
        $this->showModal = true;
    }

    public function save(): void
    {
        $isEdit = (bool) $this->editingId;

        $this->handleModalAction(function () {
            $data = $this->validate([
                'code' => 'required|string|max:20',
                'fiscal_year' => 'required|integer|min:2000|max:2100',
                'label' => 'required|string|max:120',
                'start_date' => 'required|date',
                'end_date' => 'required|date|after_or_equal:start_date',
                'status' => 'required|in:draft,open,provisional_close,closed',
                'is_current' => 'boolean',
            ]);

            if ($this->is_current) {
                Exercise::query()->where('is_current', true)->update(['is_current' => false]);
            }

            if ($this->editingId) {
                Exercise::query()->findOrFail($this->editingId)->update($data);
            } else {
                $exercise = Exercise::query()->create(array_merge($data, [
                    'opened_at' => $data['status'] === 'open' ? now() : null,
                ]));

                $start = \Carbon\Carbon::parse($data['start_date']);
                $end = \Carbon\Carbon::parse($data['end_date']);

                FiscalPeriod::query()->create([
                    'exercise_id' => $exercise->id,
                    'code' => 'S1',
                    'label' => '1er semestre '.$exercise->fiscal_year,
                    'start_date' => $start,
                    'end_date' => $start->copy()->addMonths(6)->subDay(),
                    'status' => 'open',
                ]);
                FiscalPeriod::query()->create([
                    'exercise_id' => $exercise->id,
                    'code' => 'S2',
                    'label' => '2e semestre '.$exercise->fiscal_year,
                    'start_date' => $start->copy()->addMonths(6),
                    'end_date' => $end,
                    'status' => 'open',
                ]);
            }
        }, $isEdit ? 'Modification enregistrée avec succès.' : 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    public function setCurrent(string $id): void
    {
        Exercise::query()->where('is_current', true)->update(['is_current' => false]);
        Exercise::query()->findOrFail($id)->update(['is_current' => true]);
        session()->flash('success', 'Exercice courant mis à jour.');
    }

    public function openExercise(string $id): void
    {
        Exercise::query()->findOrFail($id)->update([
            'status' => 'open',
            'opened_at' => now(),
        ]);
        session()->flash('success', 'Exercice ouvert.');
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->fiscal_year = (int) date('Y');
        $this->label = '';
        $this->start_date = date('Y').'-01-01';
        $this->end_date = date('Y').'-12-31';
        $this->status = 'draft';
        $this->is_current = false;
    }

    public function render()
    {
        $exercises = Exercise::query()
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('code', 'like', "%{$this->search}%")
                    ->orWhere('label', 'like', "%{$this->search}%");
            }))
            ->when($this->statusFilter, fn ($q) => $q->where('status', $this->statusFilter))
            ->orderByDesc('fiscal_year')
            ->paginate(10);

        return view('livewire.budget.exercises-index', [
            'exercises' => $exercises,
            'stats' => [
                'total' => Exercise::count(),
                'open' => Exercise::where('status', 'open')->count(),
                'current' => Exercise::where('is_current', true)->value('fiscal_year'),
                'closed' => Exercise::where('status', 'closed')->count(),
                'upcoming' => Exercise::where('status', 'draft')->count(),
            ],
        ]);
    }
}
