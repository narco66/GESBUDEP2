<?php

namespace App\Livewire\Planification;

use App\Models\Exercise;
use App\Models\RbmNode;
use App\Models\RbmVersion;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Cadres logiques — GESBUDEP')]
class LogicalFrameworksIndex extends Component
{
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('rbm.view');
    }

    public function render()
    {
        $exercise = Exercise::current();
        $rbmVersion = $exercise
            ? RbmVersion::query()->where('exercise_id', $exercise->id)->where('status', 'approved')->first()
            : null;

        $frameworks = collect();
        if ($rbmVersion) {
            $query = RbmNode::query()
                ->where('version_id', $rbmVersion->id)
                ->whereNull('parent_id')
                ->with(['nodeType', 'children.children.children', 'indicators']);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('code', 'like', "%{$this->search}%")
                        ->orWhere('label', 'like', "%{$this->search}%");
                });
            }

            $frameworks = $query->orderBy('code')->get();
        }

        return view('livewire.planification.logical-frameworks-index', [
            'exercise' => $exercise,
            'rbmVersion' => $rbmVersion,
            'frameworks' => $frameworks,
        ]);
    }
}
