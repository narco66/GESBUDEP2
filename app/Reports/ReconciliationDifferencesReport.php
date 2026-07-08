<?php

namespace App\Reports;

use App\Enums\DifferenceStatus;
use App\Enums\ReconciliationType;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Reports\Contracts\ReportInterface;

/**
 * RPT-RAP-01 — État des écarts de rapprochement non résolus (§35), par type : nombre d'écarts ouverts,
 * dont critiques, et montant cumulé de différence. De rapprochement.
 */
class ReconciliationDifferencesReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-RAP-01';
    }

    public function title(): string
    {
        return 'État des écarts de rapprochement';
    }

    public function description(): string
    {
        return 'Écarts de rapprochement non résolus par type, avec gravité et montant cumulé.';
    }

    public function category(): string
    {
        return 'rapprochement';
    }

    public function permission(): string
    {
        return 'reconciliation.view';
    }

    public function generate(Exercise $exercise): array
    {
        $open = ReconciliationDifference::query()
            ->where('exercise_id', $exercise->id)
            ->whereIn('status', DifferenceStatus::OPEN)
            ->get();

        $rows = [];
        $totalCount = 0;
        $totalAmount = 0.0;

        foreach (ReconciliationType::cases() as $type) {
            $group = $open->where('reconciliation_type', $type->value);
            if ($group->isEmpty()) {
                continue;
            }
            $count = $group->count();
            $critical = $group->where('severity', 'critical')->count();
            $amount = (float) $group->sum(fn ($d) => abs((float) $d->difference_amount));
            $totalCount += $count;
            $totalAmount += $amount;
            $rows[] = [$type->label(), $count, $critical, $amount];
        }

        $rows[] = ['TOTAL', $totalCount, $open->where('severity', 'critical')->count(), $totalAmount];

        return [
            'headers' => ['Type de rapprochement', 'Écarts ouverts', 'Critiques', 'Montant cumulé'],
            'rows' => $rows,
            'meta' => ['Écarts ouverts' => $totalCount],
        ];
    }
}
