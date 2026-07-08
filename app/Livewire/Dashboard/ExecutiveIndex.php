<?php

namespace App\Livewire\Dashboard;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Services\Analytics\BiAnalyticsService;
use App\Services\Budget\BudgetLedgerService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tableau de bord exécutif — GESBUDEP')]
class ExecutiveIndex extends Component
{
    public function mount(): void
    {
        $this->authorize('dashboard.executive.view');
    }

    public function render()
    {
        $exercise = Exercise::current();
        $ledger = app(BudgetLedgerService::class);

        $totals = ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0];
        $byStructure = collect();
        $pipeline = [];
        $liquidated = 0;

        if ($exercise) {
            $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
            if ($budget?->currentVersion) {
                $totals = $ledger->versionTotals($budget->currentVersion->id);

                $lines = BudgetLine::query()
                    ->where('budget_version_id', $budget->currentVersion->id)
                    ->with('organizationUnit')
                    ->get();

                $byStructure = $lines->groupBy('organization_unit_id')->map(function ($group) use ($ledger) {
                    $unit = $group->first()->organizationUnit;

                    return [
                        'label' => $unit?->short_label ?? $unit?->label ?? 'Non affecté',
                        'revised' => $group->sum(fn ($l) => $ledger->lineBalances($l)['revised']),
                        'engaged' => $group->sum(fn ($l) => $ledger->lineBalances($l)['engaged']),
                        'paid' => $group->sum(fn ($l) => $ledger->lineBalances($l)['paid']),
                    ];
                })->values();
            }

            $liquidated = (float) Liquidation::query()->where('exercise_id', $exercise->id)->where('status', 'validated')->sum('net_amount');

            $pipeline = [
                ['label' => 'Besoins soumis', 'count' => Need::query()->where('exercise_id', $exercise->id)->whereIn('status', ['submitted', 'in_review'])->count()],
                ['label' => 'Engagements visés', 'count' => Commitment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['approved', 'vised'])->count()],
                ['label' => 'Liquidations validées', 'count' => Liquidation::query()->where('exercise_id', $exercise->id)->where('status', 'validated')->count()],
                ['label' => 'Paiements exécutés', 'count' => Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'reconciled'])->count(), 'amount' => (float) Payment::query()->where('exercise_id', $exercise->id)->whereIn('status', ['executed', 'reconciled'])->sum('amount')],
            ];
        }

        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $pct = fn ($p, $t) => $t > 0 ? round(($p / $t) * 100, 1) : 0;

        $pctEngaged = $pct($totals['engaged'], $totals['revised']);
        $pctPaid = $pct($totals['paid'], $totals['revised']);
        $pctAvailable = $pct($totals['available'], $totals['revised']);

        $executionChart = [
            ['label' => 'Disponible', 'value' => $totals['available'], 'pct' => $pctAvailable, 'color' => 'bg-green-500'],
            ['label' => 'Engagé', 'value' => $totals['engaged'], 'pct' => $pctEngaged, 'color' => 'bg-purple-500'],
            ['label' => 'Payé', 'value' => $totals['paid'], 'pct' => $pctPaid, 'color' => 'bg-teal-500'],
        ];

        // Agrégats d'affichage (lecture seule) — voir BiAnalyticsService.
        $bi = app(BiAnalyticsService::class);
        $monthly = $exercise ? $bi->monthlyExecutionTrend($exercise) : ['labels' => [], 'engaged' => [], 'liquidated' => [], 'paid' => []];
        $byPillar = $exercise ? $bi->executionByPillar($exercise) : [];
        $lateActivities = $exercise ? $bi->lateActivities($exercise, 5) : [];

        return view('livewire.dashboard.executive-index', [
            'exercise' => $exercise,
            'totals' => $totals,
            'liquidated' => $liquidated,
            'byStructure' => $byStructure,
            'pipeline' => $pipeline,
            'executionChart' => $executionChart,
            'monthly' => $monthly,
            'byPillar' => $byPillar,
            'lateActivities' => $lateActivities,
            'fmt' => $fmt,
            'pct' => $pct,
        ]);
    }
}
