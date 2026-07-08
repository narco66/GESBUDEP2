<?php

namespace App\Services\Monitoring;

use App\Enums\ReconciliationType;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\PapItem;
use App\Services\Budget\BudgetLedgerService;

/**
 * Module « Rapprochement budgétaire » — Lot 5 (§19-20). Rapproche BUDGET ↔ EXÉCUTION (dépassements de
 * crédit par ligne) et PAP ↔ BUDGET (consommation supérieure au budget PAP). Calcul depuis les sources
 * (BudgetLedgerService, PapItem) ; seuls les écarts sont persistés.
 */
class BudgetReconciliationService
{
    public function __construct(
        private readonly ReconciliationDifferenceRecorder $recorder,
        private readonly BudgetLedgerService $ledger,
    ) {}

    /**
     * @return array<string, int>
     */
    public function run(?Exercise $exercise = null): array
    {
        return [
            'budget_execution' => count($this->budgetExecution($exercise)),
            'pap_budget' => count($this->papBudget($exercise)),
        ];
    }

    /**
     * Dépassements budgétaires par ligne (crédit consommé au-delà du révisé) — §19.
     *
     * @return array<int, array<string, mixed>>
     */
    public function budgetExecution(?Exercise $exercise = null, bool $persist = true): array
    {
        $exercise = $exercise ?? Exercise::current();
        $gaps = [];

        $version = $exercise
            ? Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()?->currentVersion
            : null;

        if (! $version) {
            return [];
        }

        $lines = BudgetLine::query()->where('budget_version_id', $version->id)->with('allocation')->get();

        foreach ($lines as $line) {
            $balances = $this->ledger->lineBalances($line);
            if (! empty($balances['is_overrun'])) {
                $gaps[] = $this->recorder->record(
                    ReconciliationType::BudgetExecution, 'over_amount', 'BudgetLine', $line->id, null, null,
                    (float) $balances['revised'], (float) $balances['revised'] + (float) $balances['overrun'],
                    'critical', 'Dépassement budgétaire : crédit consommé au-delà du révisé.',
                    $line->organization_unit_id, $exercise, $persist
                );
            }
        }

        return array_filter($gaps);
    }

    /**
     * Activités PAP en dépassement de leur budget (réalisé > prévu) — §20.
     *
     * @return array<int, array<string, mixed>>
     */
    public function papBudget(?Exercise $exercise = null, bool $persist = true): array
    {
        $exercise = $exercise ?? Exercise::current();
        $gaps = [];

        foreach (PapItem::query()->with('rbmNode')->get() as $item) {
            $planned = (float) $item->planned_cost;
            $actual = (float) $item->actual_cost;

            if ($planned > 0 && $actual > $planned) {
                $gaps[] = $this->recorder->record(
                    ReconciliationType::PapBudget, 'over_amount', 'PapItem', $item->id, null, null,
                    $planned, $actual, 'high', 'Consommation supérieure au budget PAP.',
                    $item->organization_unit_id, $exercise, $persist
                );
            }
        }

        return array_filter($gaps);
    }
}
