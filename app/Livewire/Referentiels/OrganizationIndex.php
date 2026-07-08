<?php

namespace App\Livewire\Referentiels;

use App\Models\Exercise;
use App\Models\OrganizationUnit;
use App\Models\OrganizationUnitType;
use App\Models\OrganizationVersion;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Structure organisationnelle — GESBUDEP')]
class OrganizationIndex extends Component
{
    use InteractsWithModalFeedback;

    public string $search = '';

    public ?string $selectedId = null;

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $code = '';

    public string $label = '';

    public string $short_label = '';

    public ?string $type_id = null;

    public ?string $parent_id = null;

    public string $status = 'active';

    public function mount(): void
    {
        $this->authorize('organization.view');
    }

    public function getVersionProperty(): ?OrganizationVersion
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            return null;
        }

        return OrganizationVersion::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'active')
            ->first();
    }

    public function openCreate(?string $parentId = null): void
    {
        $this->authorize('organization.manage');
        $this->clearModalFeedback();
        $this->resetForm();
        $this->parent_id = $parentId;
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->authorize('organization.manage');
        $this->clearModalFeedback();
        $unit = OrganizationUnit::query()->with('type')->findOrFail($id);
        $this->editingId = $unit->id;
        $this->code = $unit->code;
        $this->label = $unit->label;
        $this->short_label = $unit->short_label ?? '';
        $this->type_id = $unit->type_id;
        $this->parent_id = $unit->parent_id;
        $this->status = $unit->status;
        $this->selectedId = $id;
        $this->showModal = true;
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
    }

    public function save(): void
    {
        $this->handleModalAction(function () {
            $this->authorize('organization.manage');

            $version = $this->version;
            if (! $version) {
                throw ValidationException::withMessages([
                    'form' => 'Aucune version organisationnelle active.',
                ]);
            }

            $data = $this->validate([
                'code' => 'required|string|max:30',
                'label' => 'required|string|max:255',
                'short_label' => 'nullable|string|max:60',
                'type_id' => 'required|uuid|exists:organization_unit_types,id',
                'parent_id' => 'nullable|uuid|exists:organization_units,id',
                'status' => 'required|in:active,inactive',
            ]);

            $payload = array_merge($data, ['version_id' => $version->id]);

            if ($this->editingId) {
                OrganizationUnit::query()->findOrFail($this->editingId)->update($payload);
            } else {
                OrganizationUnit::query()->create($payload);
            }
        }, $this->editingId ? 'Modification enregistrée avec succès.' : 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->code = '';
        $this->label = '';
        $this->short_label = '';
        $this->type_id = OrganizationUnitType::query()->value('id');
        $this->parent_id = null;
        $this->status = 'active';
    }

    public function render()
    {
        $version = $this->version;
        $units = collect();

        if ($version) {
            $query = OrganizationUnit::query()
                ->where('version_id', $version->id)
                ->with(['type', 'children.type']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('code', 'like', "%{$this->search}%")
                        ->orWhere('label', 'like', "%{$this->search}%");
                });
            }

            $units = $query->whereNull('parent_id')->orderBy('code')->get();
        }

        $selected = $this->selectedId
            ? OrganizationUnit::query()->with(['type', 'parent'])->find($this->selectedId)
            : null;

        return view('livewire.referentiels.organization-index', [
            'version' => $version,
            'units' => $units,
            'selected' => $selected,
            'types' => OrganizationUnitType::query()->where('is_active', true)->orderBy('hierarchy_level')->get(),
            'stats' => [
                'total' => $version ? OrganizationUnit::where('version_id', $version->id)->count() : 0,
            ],
        ]);
    }
}
