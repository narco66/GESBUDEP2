<?php

namespace App\Livewire\Planification;

use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\RbmVersion;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Indicateurs de performance — GESBUDEP')]
class IndicatorsIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('indicators.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $exercise = Exercise::current();
        $rbmVersion = $exercise
            ? RbmVersion::query()->where('exercise_id', $exercise->id)->where('status', 'approved')->first()
            : null;

        $indicators = collect();
        if ($rbmVersion) {
            $nodeIds = \App\Models\RbmNode::query()->where('version_id', $rbmVersion->id)->pluck('id');

            $query = Indicator::query()
                ->whereIn('rbm_node_id', $nodeIds)
                ->with(['rbmNode', 'indicatorType', 'unit']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('code', 'like', "%{$this->search}%")
                        ->orWhere('label', 'like', "%{$this->search}%");
                });
            }

            $indicators = $query->orderBy('code')->paginate(15);
        }

        return view('livewire.planification.indicators-index', [
            'exercise' => $exercise,
            'rbmVersion' => $rbmVersion,
            'indicators' => $indicators,
        ]);
    }
}
