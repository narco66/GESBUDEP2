<?php

namespace App\Reports;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;
use App\Services\Budget\BudgetLedgerService;

class BudgetSituationReport implements ReportInterface
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    public function code(): string
    {
        return 'RPT-BUD-01';
    }

    public function title(): string
    {
        return 'Situation budgétaire';
    }

    public function description(): string
    {
        return 'Synthèse des crédits par ligne budgétaire (révisé, engagé, payé, disponible).';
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
        $lines = collect();

        if ($budget?->currentVersion) {
            $lines = BudgetLine::query()
                ->where('budget_version_id', $budget->currentVersion->id)
                ->with(['economicItem', 'organizationUnit'])
                ->orderBy('code')
                ->get()
                ->map(function ($line) {
                    $b = $this->ledger->lineBalances($line);

                    return [
                        'code' => $line->code,
                        'label' => $line->label,
                        'structure' => $line->organizationUnit?->short_label ?? '—',
                        'revised' => $b['revised'],
                        'engaged' => $b['engaged'],
                        'paid' => $b['paid'],
                        'available' => $b['available'],
                        'rate' => $b['engagement_rate'],
                    ];
                });
        }

        $totals = $budget?->currentVersion
            ? $this->ledger->versionTotals($budget->currentVersion->id)
            : ['revised' => 0, 'engaged' => 0, 'paid' => 0, 'available' => 0];

        return [
            'headers' => ['Code', 'Libellé', 'Structure', 'Révisé', 'Engagé', 'Payé', 'Disponible', 'Taux %'],
            'rows' => $lines->map(fn ($r) => [
                $r['code'], $r['label'], $r['structure'],
                $r['revised'], $r['engaged'], $r['paid'], $r['available'], $r['rate'],
            ])->all(),
            'meta' => [
                'totals' => $totals,
                'generated_at' => now()->toIso8601String(),
            ],
        ];
    }
}
