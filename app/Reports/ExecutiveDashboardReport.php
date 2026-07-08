<?php

namespace App\Reports;

use App\Models\Budget;
use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Indicator;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\RbmVersion;
use App\Reports\Contracts\ReportInterface;
use App\Services\Budget\BudgetLedgerService;

class ExecutiveDashboardReport implements ReportInterface
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function code(): string
    {
        return 'RPT-EXE-01';
    }

    public function title(): string
    {
        return 'Tableau de bord exécutif';
    }

    public function description(): string
    {
        return 'Synthèse exécutive consolidée : budget, dépense et performance.';
    }

    public function category(): string
    {
        return 'executive';
    }

    public function permission(): string
    {
        return 'dashboard.executive.view';
    }

    public function generate(Exercise $exercise): array
    {
        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        $totals = $budget?->currentVersion
            ? $this->ledger->versionTotals($budget->currentVersion->id)
            : ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0];

        $liquidated = (float) Liquidation::query()
            ->where('exercise_id', $exercise->id)->where('status', 'validated')->sum('net_amount');

        $rbmVersion = RbmVersion::query()->where('exercise_id', $exercise->id)->where('status', 'approved')->first();
        $indicatorsCount = $rbmVersion
            ? Indicator::query()->whereHas('rbmNode', fn ($q) => $q->where('version_id', $rbmVersion->id))->count()
            : 0;

        $kpiRows = [
            ['Budget révisé', $totals['revised']],
            ['Crédits disponibles', $totals['available']],
            ['Total engagé', $totals['engaged']],
            ['Total liquidé', $liquidated],
            ['Total payé', $totals['paid']],
            ['Besoins en validation', Need::query()->where('exercise_id', $exercise->id)->whereIn('status', ['submitted', 'in_review'])->count()],
            ['Engagements à viser', Commitment::query()->where('exercise_id', $exercise->id)->where('status', 'reserved')->count()],
            ['Indicateurs PAP actifs', $indicatorsCount],
        ];

        return [
            'headers' => ['Indicateur', 'Valeur'],
            'rows' => $kpiRows,
            'meta' => ['totals' => $totals, 'liquidated' => $liquidated],
        ];
    }
}
