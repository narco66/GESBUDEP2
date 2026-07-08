<?php

namespace App\Reports;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;
use App\Services\Budget\BudgetLedgerService;

class CreditsByStructureReport implements ReportInterface
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function code(): string
    {
        return 'RPT-BUD-03';
    }

    public function title(): string
    {
        return 'Crédits par structure';
    }

    public function description(): string
    {
        return 'Ventilation des crédits budgétaires par unité organisationnelle.';
    }

    public function category(): string
    {
        return 'budget';
    }

    public function permission(): string
    {
        return 'reports.view';
    }

    public function generate(Exercise $exercise): array
    {
        $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
        $aggregates = [];

        if ($budget?->currentVersion) {
            $lines = BudgetLine::query()
                ->where('budget_version_id', $budget->currentVersion->id)
                ->with('organizationUnit')
                ->get();

            foreach ($lines as $line) {
                $key = $line->organization_unit_id ?? 'none';
                if (! isset($aggregates[$key])) {
                    $aggregates[$key] = [
                        'code' => $line->organizationUnit?->code ?? '—',
                        'label' => $line->organizationUnit?->short_label ?? $line->organizationUnit?->label ?? 'Non affecté',
                        'revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0, 'lines' => 0,
                    ];
                }
                $b = $this->ledger->lineBalances($line);
                $aggregates[$key]['revised'] += $b['revised'];
                $aggregates[$key]['engaged'] += $b['engaged'];
                $aggregates[$key]['paid'] += $b['paid'];
                $aggregates[$key]['available'] += $b['available'];
                $aggregates[$key]['lines']++;
            }
        }

        usort($aggregates, fn ($a, $b) => strcmp($a['code'], $b['code']));

        return [
            'headers' => ['Code', 'Structure', 'Lignes', 'Révisé', 'Engagé', 'Payé', 'Disponible'],
            'rows' => array_map(fn ($r) => [
                $r['code'], $r['label'], $r['lines'],
                $r['revised'], $r['engaged'], $r['paid'], $r['available'],
            ], array_values($aggregates)),
            'meta' => ['structures' => count($aggregates)],
        ];
    }
}
