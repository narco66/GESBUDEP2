<?php

namespace App\Livewire\Referentiels;

use App\Models\ThirdParty;
use App\Support\Format;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Partenaires techniques et financiers — GESBUDEP')]
class PartnersIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $filterStatus = '';

    public string $filterType = '';

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $code = '';

    public string $legal_name = '';

    public string $type = 'bilateral';

    public string $country_code = '';

    public string $country_label = '';

    public string $status = 'active';

    public function mount(): void
    {
        $this->authorize('partners.view');
    }

    public function openCreate(): void
    {
        $this->authorize('partners.manage');
        $this->clearModalFeedback();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->authorize('partners.manage');
        $this->clearModalFeedback();
        $partner = ThirdParty::query()->findOrFail($id);
        $this->editingId = $partner->id;
        $this->code = $partner->code;
        $this->legal_name = $partner->legal_name;
        $this->type = $partner->type;
        $this->country_code = $partner->country_code ?? '';
        $this->country_label = $partner->country_label ?? '';
        $this->status = $partner->status;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->handleModalAction(function () {
            $this->authorize('partners.manage');

            $data = $this->validate([
                'code' => 'required|string|max:30',
                'legal_name' => 'required|string|max:255',
                'type' => 'required|in:bilateral,multilateral,onu,partner',
                'country_code' => 'nullable|string|max:3',
                'country_label' => 'nullable|string|max:120',
                'status' => 'required|in:active,inactive',
            ]);

            if ($this->editingId) {
                ThirdParty::query()->findOrFail($this->editingId)->update($data);
            } else {
                ThirdParty::query()->create($data);
            }
        }, $this->editingId ? 'Modification enregistrée avec succès.' : 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    public function delete(string $id): void
    {
        $this->authorize('partners.manage');
        ThirdParty::query()->findOrFail($id)->delete();
        session()->flash('success', 'Suppression effectuée avec succès.');
        $this->dispatch('toast', type: 'success', message: 'Suppression effectuée avec succès.');
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->legal_name = '';
        $this->type = 'bilateral';
        $this->country_code = '';
        $this->country_label = '';
        $this->status = 'active';
    }

    public function render()
    {
        $query = ThirdParty::query()->partners();

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('code', 'like', "%{$this->search}%")
                    ->orWhere('legal_name', 'like', "%{$this->search}%")
                    ->orWhere('country_label', 'like', "%{$this->search}%");
            });
        }
        if ($this->filterStatus) {
            $query->where('status', $this->filterStatus);
        }
        if ($this->filterType) {
            $query->where('type', $this->filterType);
        }

        return view('livewire.referentiels.partners-index', [
            'partners' => $query->orderBy('code')->paginate(10),
            'stats' => [
                'total' => ThirdParty::partners()->count(),
                'active' => ThirdParty::partners()->where('status', 'active')->count(),
                'inactive' => ThirdParty::partners()->where('status', 'inactive')->count(),
            ],
        ]);
    }
}
