<?php

namespace App\Livewire\Referentiels;

use App\Models\Exercise;
use App\Models\NomenclatureItem;
use App\Models\NomenclatureVersion;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Nomenclature budgétaire — GESBUDEP')]
class NomenclatureIndex extends Component
{
    use InteractsWithModalFeedback;

    public string $search = '';

    public ?string $selectedId = null;

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $code = '';

    public string $label = '';

    public int $level_no = 1;

    public ?string $parent_id = null;

    public string $status = 'active';

    public function mount(): void
    {
        $this->authorize('nomenclature.view');
    }

    public function getVersionProperty(): ?NomenclatureVersion
    {
        $exercise = Exercise::current();
        if (! $exercise) {
            return null;
        }

        return NomenclatureVersion::query()
            ->where('exercise_id', $exercise->id)
            ->where('status', 'active')
            ->with('dimension')
            ->first();
    }

    public function openCreate(?string $parentId = null): void
    {
        $this->authorize('nomenclature.manage');
        $this->clearModalFeedback();
        $this->resetForm();
        $this->parent_id = $parentId;
        if ($parentId) {
            $parent = NomenclatureItem::query()->find($parentId);
            $this->level_no = ($parent?->level_no ?? 0) + 1;
        }
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->authorize('nomenclature.manage');
        $this->clearModalFeedback();
        $item = NomenclatureItem::query()->findOrFail($id);
        $this->editingId = $item->id;
        $this->code = $item->code;
        $this->label = $item->label;
        $this->level_no = $item->level_no;
        $this->parent_id = $item->parent_id;
        $this->status = $item->status;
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
            $this->authorize('nomenclature.manage');

            $version = $this->version;
            if (! $version) {
                throw ValidationException::withMessages([
                    'form' => 'Aucune version de nomenclature active.',
                ]);
            }

            $data = $this->validate([
                'code' => 'required|string|max:30',
                'label' => 'required|string|max:255',
                'level_no' => 'required|integer|min:1|max:4',
                'parent_id' => 'nullable|uuid|exists:nomenclature_items,id',
                'status' => 'required|in:active,inactive',
            ]);

            $payload = array_merge($data, ['version_id' => $version->id]);

            if ($this->editingId) {
                NomenclatureItem::query()->findOrFail($this->editingId)->update($payload);
            } else {
                NomenclatureItem::query()->create($payload);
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
        $this->level_no = 1;
        $this->parent_id = null;
        $this->status = 'active';
    }

    public function render()
    {
        $version = $this->version;
        $items = collect();

        if ($version) {
            $query = NomenclatureItem::query()
                ->where('version_id', $version->id)
                ->with('children');

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('code', 'like', "%{$this->search}%")
                        ->orWhere('label', 'like', "%{$this->search}%");
                });
            }

            $items = $query->whereNull('parent_id')->orderBy('code')->get();
        }

        $selected = $this->selectedId
            ? NomenclatureItem::query()->with('parent')->find($this->selectedId)
            : null;

        return view('livewire.referentiels.nomenclature-index', [
            'version' => $version,
            'items' => $items,
            'selected' => $selected,
            'stats' => [
                'total' => $version ? NomenclatureItem::where('version_id', $version->id)->count() : 0,
                'chapters' => $version ? NomenclatureItem::where('version_id', $version->id)->where('level_no', 1)->count() : 0,
            ],
        ]);
    }
}
