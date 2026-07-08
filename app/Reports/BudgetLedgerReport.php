<?php

namespace App\Reports;

use App\Models\BudgetLedgerEntry;
use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;

class BudgetLedgerReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-BUD-02';
    }

    public function title(): string
    {
        return 'Grand livre budgétaire';
    }

    public function description(): string
    {
        return 'Journal chronologique des écritures budgétaires de l\'exercice.';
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
        $entries = BudgetLedgerEntry::query()
            ->where('exercise_id', $exercise->id)
            ->with(['budgetLine'])
            ->orderBy('business_date')
            ->orderBy('created_at')
            ->get();

        return [
            'headers' => ['Date', 'Référence', 'Ligne', 'Type', 'Débit', 'Crédit'],
            'rows' => $entries->map(fn ($e) => [
                $e->business_date?->format('d/m/Y'),
                $e->reference ?? '—',
                $e->budgetLine?->code ?? '—',
                $e->entry_type,
                (float) $e->debit,
                (float) $e->credit,
            ])->all(),
            'meta' => [
                'count' => $entries->count(),
                'total_debit' => $entries->sum('debit'),
                'total_credit' => $entries->sum('credit'),
            ],
        ];
    }
}
