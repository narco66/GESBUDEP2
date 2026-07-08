<?php

namespace App\Livewire\Suivi;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\IndicatorValue;
use App\Models\PapItem;
use App\Models\PapVersion;
use App\Models\RbmVersion;
use App\Services\Budget\BudgetLedgerService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Suivi performance — GESBUDEP')]
class PerformanceIndex extends Component
{
    public ?string $selectedIndicatorId = null;

    public string $actualValue = '';

    public string $recordedAt = '';

    public ?string $editingPapId = null;

    public string $papActualCost = '';

    public function mount(): void
    {
        $this->authorize('dashboard.view');
        $this->recordedAt = now()->toDateString();
    }

    public function recordIndicatorValue(): void
    {
        $this->authorize('performance.manage');

        $exercise = Exercise::current();
        if (! $exercise) {
            return;
        }

        $data = $this->validate([
            'selectedIndicatorId' => 'required|uuid|exists:indicators,id',
            'actualValue' => 'required|numeric',
            'recordedAt' => 'required|date',
        ]);

        IndicatorValue::query()->create([
            'indicator_id' => $data['selectedIndicatorId'],
            'exercise_id' => $exercise->id,
            'actual_value' => $data['actualValue'],
            'recorded_at' => $data['recordedAt'],
            'recorded_by' => auth()->id(),
        ]);

        $this->reset(['selectedIndicatorId', 'actualValue']);
        $this->recordedAt = now()->toDateString();
        session()->flash('success', 'Réalisation enregistrée.');
    }

    public function savePapActual(string $papItemId): void
    {
        $this->authorize('performance.manage');

        $this->validate(['papActualCost' => 'required|numeric|min:0']);

        PapItem::query()->findOrFail($papItemId)->update([
            'actual_cost' => $this->papActualCost,
        ]);

        $this->reset(['editingPapId', 'papActualCost']);
        session()->flash('success', 'Coût réalisé PAP mis à jour.');
    }

    public function editPap(string $id, string $current): void
    {
        $this->editingPapId = $id;
        $this->papActualCost = $current;
    }

    public function render()
    {
        $exercise = Exercise::current();
        $ledger = app(BudgetLedgerService::class);

        $budgetExecution = collect();
        $papItems = collect();
        $indicators = collect();

        if ($exercise) {
            $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
            if ($budget?->currentVersion) {
                $budgetExecution = BudgetLine::query()
                    ->where('budget_version_id', $budget->currentVersion->id)
                    ->with(['organizationUnit', 'papItem.rbmNode'])
                    ->get()
                    ->map(function ($line) use ($ledger) {
                        $b = $ledger->lineBalances($line);

                        return [
                            'code' => $line->code,
                            'label' => $line->label,
                            'pap' => $line->papItem?->rbmNode?->code,
                            'revised' => $b['revised'],
                            'engaged' => $b['engaged'],
                            'paid' => $b['paid'],
                            'rate' => $b['engagement_rate'],
                        ];
                    });
            }

            $papVersion = PapVersion::query()
                ->whereHas('pap', fn ($q) => $q->where('exercise_id', $exercise->id))
                ->where('status', 'approved')
                ->first();

            if ($papVersion) {
                $papItems = PapItem::query()
                    ->where('pap_version_id', $papVersion->id)
                    ->with('rbmNode')
                    ->get();
            }

            $rbmVersion = RbmVersion::query()->where('exercise_id', $exercise->id)->where('status', 'approved')->first();
            if ($rbmVersion) {
                $indicators = Indicator::query()
                    ->whereHas('rbmNode', fn ($q) => $q->where('version_id', $rbmVersion->id))
                    ->with(['unit', 'values' => fn ($q) => $q->where('exercise_id', $exercise->id)->latest('recorded_at')])
                    ->orderBy('code')
                    ->get();
            }
        }

        $totalActual = $papItems->sum('actual_cost');
        $totalPlanned = $papItems->sum('planned_cost');

        return view('livewire.suivi.performance-index', [
            'exercise' => $exercise,
            'budgetExecution' => $budgetExecution,
            'papItems' => $papItems,
            'indicators' => $indicators,
            'totalPlanned' => $totalPlanned,
            'totalActual' => $totalActual,
            'variance' => $totalPlanned - $totalActual,
        ]);
    }
}
