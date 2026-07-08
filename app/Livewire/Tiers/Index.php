<?php

namespace App\Livewire\Tiers;

use App\Enums\ThirdPartyStatus;
use App\Models\ThirdParty;
use App\Models\ThirdPartyCategory;
use App\Services\ThirdParty\ThirdPartyQualificationService;
use App\Services\ThirdParty\ThirdPartyService;
use App\Support\Traits\InteractsWithModalFeedback;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Liste du référentiel des Tiers (Lot 8) : recherche, filtres (type/statut/risque/catégorie), bandeau
 * de synthèse, création rapide et actions de qualification. Référentiel global (tiers.view / view-all).
 */
#[Layout('layouts.app')]
#[Title('Tiers — GESBUDEP')]
class Index extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public string $typeFilter = '';

    public string $statusFilter = '';

    public string $riskFilter = '';

    public string $categoryFilter = '';

    public bool $showModal = false;

    // Création rapide.
    public bool $is_person = false;

    public string $type = 'supplier';

    public string $legal_name = '';

    public string $tax_id = '';

    public string $email = '';

    public string $phone = '';

    public function mount(): void
    {
        $this->authorize('tiers.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'typeFilter', 'statusFilter', 'riskFilter', 'categoryFilter'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'typeFilter', 'statusFilter', 'riskFilter', 'categoryFilter']);
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('tiers.create');
        $this->clearModalFeedback();
        $this->reset(['is_person', 'type', 'legal_name', 'tax_id', 'email', 'phone']);
        $this->type = 'supplier';
        $this->showModal = true;
    }

    public function save(ThirdPartyService $service): void
    {
        $this->handleModalAction(function () use ($service) {
            $this->authorize('tiers.create');
            $data = $this->validate([
                'is_person' => 'boolean',
                'type' => 'required|string|max:30',
                'legal_name' => 'required|string|max:255',
                'tax_id' => 'nullable|string|max:60',
                'email' => 'nullable|email|max:255',
                'phone' => 'nullable|string|max:60',
            ]);
            $service->create($data, auth()->id());
        }, 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->reset(['is_person', 'type', 'legal_name', 'tax_id', 'email', 'phone']);
            $this->type = 'supplier';
        });
    }

    public function submit(string $id, ThirdPartyQualificationService $service): void
    {
        $this->authorize('tiers.qualify');
        $service->submit($this->find($id), auth()->id());
        session()->flash('success', 'Tiers soumis à la qualification.');
    }

    public function validateTier(string $id, ThirdPartyQualificationService $service): void
    {
        $this->authorize('tiers.validate');
        $service->validate($this->find($id), auth()->id());
        session()->flash('success', 'Tiers validé.');
    }

    private function find(string $id): ThirdParty
    {
        return ThirdParty::query()->findOrFail($id);
    }

    public function render()
    {
        $query = ThirdParty::query()->withCount(['bankAccounts', 'documents']);

        if ($this->search) {
            $term = "%{$this->search}%";
            $query->where(fn ($q) => $q->where('code', 'like', $term)
                ->orWhere('legal_name', 'like', $term)
                ->orWhere('commercial_name', 'like', $term)
                ->orWhere('tax_id', 'like', $term)
                ->orWhere('email', 'like', $term));
        }
        if ($this->typeFilter) {
            $query->where('type', $this->typeFilter);
        }
        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }
        if ($this->riskFilter) {
            $query->where('risk_level', $this->riskFilter);
        }
        if ($this->categoryFilter) {
            $query->whereHas('categories', fn ($c) => $c->where('third_party_categories.id', $this->categoryFilter));
        }

        $tiers = $query->latest()->paginate(15);

        // Bandeau de synthèse par statut.
        $counts = ThirdParty::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $sum = fn (array $st) => (int) collect($st)->sum(fn ($s) => (int) ($counts[$s] ?? 0));
        $synthesis = [
            ['label' => 'À qualifier', 'value' => $sum(['draft', 'incomplete', 'in_verification', 'awaiting_completion']), 'color' => 'warning', 'icon' => 'clock'],
            ['label' => 'Validés / actifs', 'value' => $sum(['validated', 'active', 'qualified']), 'color' => 'success', 'icon' => 'check-circle'],
            ['label' => 'Suspendus', 'value' => $sum(['suspended']), 'color' => 'amber', 'icon' => 'clock'],
            ['label' => 'Bloqués / rejetés', 'value' => $sum(['blocked', 'rejected']), 'color' => 'danger', 'icon' => 'x-circle'],
            ['label' => 'Archivés', 'value' => $sum(['archived']), 'color' => 'gray', 'icon' => 'folder'],
        ];

        return view('livewire.tiers.index', [
            'tiers' => $tiers,
            'synthesis' => $synthesis,
            'categories' => ThirdPartyCategory::query()->where('is_active', true)->orderBy('label')->get(),
            'statuses' => ThirdPartyStatus::cases(),
        ]);
    }
}
