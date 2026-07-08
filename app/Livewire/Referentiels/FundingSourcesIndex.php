<?php

namespace App\Livewire\Referentiels;

use App\Models\Currency;
use App\Models\Exercise;
use App\Models\FundingSource;
use App\Support\Format;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Sources de financement — GESBUDEP')]
class FundingSourcesIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public string $filterType = '';

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $code = '';

    public string $label = '';

    public string $type = 'internal';

    public ?string $currency_id = null;

    public string $planned_amount = '0';

    public string $status = 'active';

    public function mount(): void
    {
        $this->authorize('funding_sources.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('funding_sources.manage');
        $this->clearModalFeedback();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->authorize('funding_sources.manage');
        $this->clearModalFeedback();
        $source = FundingSource::query()->findOrFail($id);
        $this->editingId = $source->id;
        $this->code = $source->code;
        $this->label = $source->label;
        $this->type = $source->type;
        $this->currency_id = $source->currency_id;
        $this->planned_amount = (string) $source->planned_amount;
        $this->status = $source->status;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->handleModalAction(function () {
            $this->authorize('funding_sources.manage');

            $data = $this->validate([
                'code' => 'required|string|max:30',
                'label' => 'required|string|max:255',
                'type' => 'required|in:internal,external',
                'currency_id' => 'required|uuid|exists:currencies,id',
                'planned_amount' => 'required|numeric|min:0',
                'status' => 'required|in:active,inactive',
            ]);

            $exercise = Exercise::current();
            $payload = array_merge($data, ['exercise_id' => $exercise?->id]);

            if ($this->editingId) {
                FundingSource::query()->findOrFail($this->editingId)->update($payload);
            } else {
                FundingSource::query()->create($payload);
            }
        }, $this->editingId ? 'Modification enregistrée avec succès.' : 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    public function delete(string $id): void
    {
        $this->authorize('funding_sources.manage');
        FundingSource::query()->findOrFail($id)->delete();
        session()->flash('success', 'Suppression effectuée avec succès.');
        $this->dispatch('toast', type: 'success', message: 'Suppression effectuée avec succès.');
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->label = '';
        $this->type = 'internal';
        $this->currency_id = Currency::query()->where('code', 'XAF')->value('id');
        $this->planned_amount = '0';
        $this->status = 'active';
    }

    public function render()
    {
        $query = FundingSource::query()->with('currency');

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('code', 'like', "%{$this->search}%")
                    ->orWhere('label', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterStatus) {
            $query->where('status', $this->filterStatus);
        }
        if ($this->filterType) {
            $query->where('type', $this->filterType);
        }

        $sources = $query->orderBy('code')->paginate(10);
        $totalPlanned = FundingSource::sum('planned_amount');

        return view('livewire.referentiels.funding-sources-index', [
            'sources' => $sources,
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->get(),
            'stats' => [
                'total' => FundingSource::count(),
                'active' => FundingSource::where('status', 'active')->count(),
                'inactive' => FundingSource::where('status', 'inactive')->count(),
                'planned' => Format::money($totalPlanned).' FCFA',
            ],
        ]);
    }
}
