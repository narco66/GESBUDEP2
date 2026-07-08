<?php

namespace App\Livewire\Planification;

use App\Models\AnnualPerformancePlan;
use App\Models\Exercise;
use App\Models\PapItem;
use App\Models\RbmNode;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Plan Annuel de Performance — GESBUDEP')]
class PapIndex extends Component
{
    public string $search = '';

    public ?string $selectedId = null;

    public function mount(): void
    {
        $this->authorize('pap.view');
    }

    public function select(string $id): void
    {
        $this->selectedId = $id;
    }

    public function render()
    {
        $exercise = Exercise::current();
        $pap = $exercise
            ? AnnualPerformancePlan::query()
                ->where('exercise_id', $exercise->id)
                ->with(['versions' => fn ($q) => $q->where('status', 'approved')->latest('version_no')])
                ->first()
            : null;

        $papVersion = $pap?->versions->first();
        $rbmVersionId = $papVersion?->rbm_version_id;

        $roots = collect();
        if ($rbmVersionId) {
            $query = RbmNode::query()
                ->where('version_id', $rbmVersionId)
                ->whereNull('parent_id')
                ->with(['nodeType', 'children.nodeType', 'children.children.nodeType', 'children.children.children']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('code', 'like', "%{$this->search}%")
                        ->orWhere('label', 'like', "%{$this->search}%");
                });
            }

            $roots = $query->orderBy('code')->get();
        }

        $papItems = $papVersion
            ? PapItem::query()->where('pap_version_id', $papVersion->id)->get()->keyBy('rbm_node_id')
            : collect();

        $selected = $this->selectedId
            ? RbmNode::query()->with(['nodeType', 'organizationUnit', 'indicators.unit'])->find($this->selectedId)
            : null;

        $selectedPapItem = $selected ? $papItems->get($selected->id) : null;

        // Total = somme des rubriques de niveau 1 (piliers) uniquement, afin d'éviter le
        // double comptage hiérarchique (chaque pilier agrège déjà ses axes/produits/activités).
        $totalPlanned = $papVersion
            ? (float) PapItem::query()
                ->where('pap_version_id', $papVersion->id)
                ->whereHas('rbmNode', fn ($q) => $q->whereNull('parent_id'))
                ->sum('planned_cost')
            : 0;

        return view('livewire.planification.pap-index', [
            'exercise' => $exercise,
            'pap' => $pap,
            'papVersion' => $papVersion,
            'roots' => $roots,
            'papItems' => $papItems,
            'selected' => $selected,
            'selectedPapItem' => $selectedPapItem,
            'totalPlanned' => $totalPlanned,
        ]);
    }
}
