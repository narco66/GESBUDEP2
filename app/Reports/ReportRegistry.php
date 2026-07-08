<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Models\ReportRun;
use App\Reports\Contracts\ReportInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ReportRegistry
{
    /** @var array<string, ReportInterface> */
    private array $reports = [];

    public function __construct(
        BudgetSituationReport $budgetSituation,
        BudgetLedgerReport $budgetLedger,
        CreditsByStructureReport $creditsByStructure,
        ExpenditurePipelineReport $expenditurePipeline,
        ExecutiveDashboardReport $executiveDashboard,
        SpendingTrendReport $spendingTrend,
        NeedsConsolidationReport $needsConsolidation,
        EngagementsConsolidationReport $engagementsConsolidation,
        LiquidationsConsolidationReport $liquidationsConsolidation,
        OrdonnancementsConsolidationReport $ordonnancementsConsolidation,
        PaymentsConsolidationReport $paymentsConsolidation,
        ThirdPartiesConsolidationReport $thirdPartiesConsolidation,
        ChainMonitoringReport $chainMonitoring,
        ReconciliationDifferencesReport $reconciliationDifferences,
        AnomaliesReport $anomalies,
        NeedModificationsReport $needModifications,
        HabilitationsSecurityReport $habilitationsSecurity,
    ) {
        foreach ([$budgetSituation, $budgetLedger, $creditsByStructure, $expenditurePipeline, $executiveDashboard, $spendingTrend, $needsConsolidation, $engagementsConsolidation, $liquidationsConsolidation, $ordonnancementsConsolidation, $paymentsConsolidation, $thirdPartiesConsolidation, $chainMonitoring, $reconciliationDifferences, $anomalies, $needModifications, $habilitationsSecurity] as $report) {
            $this->reports[$report->code()] = $report;
        }
    }

    /** @return Collection<int, ReportInterface> */
    public function all(): Collection
    {
        return collect($this->reports)->values();
    }

    public function get(string $code): ReportInterface
    {
        if (! isset($this->reports[$code])) {
            throw new InvalidArgumentException("Rapport inconnu : {$code}");
        }

        return $this->reports[$code];
    }

    public function run(string $code, Exercise $exercise, string $format = 'html'): array
    {
        $report = $this->get($code);
        $data = $report->generate($exercise);

        ReportRun::query()->create([
            'exercise_id' => $exercise->id,
            'report_code' => $code,
            'format' => $format,
            'status' => 'completed',
            'parameters' => [],
            'generated_by' => Auth::id(),
            'generated_at' => now(),
        ]);

        return $data;
    }
}
