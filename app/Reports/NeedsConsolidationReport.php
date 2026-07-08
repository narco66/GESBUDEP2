<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Models\Need;
use App\Reports\Contracts\ReportInterface;

/**
 * Consolidation des expressions de besoins par structure et par rattachement PAP (Lot 8).
 * Montants estimés agrégés ; le rattachement (PAP / hors-PAP / mixte) est celui dérivé de
 * l'imputation budgétaire (voir NeedService::classifyPap), cohérent avec la consolidation
 * budgétaire globale de la CEEAC.
 */
class NeedsConsolidationReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-EB-01';
    }

    public function title(): string
    {
        return 'Consolidation des expressions de besoins';
    }

    public function description(): string
    {
        return 'Répartition des besoins par structure et par rattachement PAP / hors-PAP (nombre et montants estimés).';
    }

    public function category(): string
    {
        return 'depense';
    }

    public function permission(): string
    {
        return 'reports.view';
    }

    public function generate(Exercise $exercise): array
    {
        $needs = Need::query()
            ->where('exercise_id', $exercise->id)
            ->with('organizationUnit')
            ->get();

        $rows = $needs
            ->groupBy('organization_unit_id')
            ->map(fn ($group) => [
                $group->first()->organizationUnit?->label ?? '— Non rattaché',
                $group->count(),
                (float) $group->sum('estimated_amount'),
                (float) $group->where('pap_status', 'aligned')->sum('estimated_amount'),
                (float) $group->where('pap_status', 'off_pap')->sum('estimated_amount'),
                (float) $group->where('pap_status', 'mixed')->sum('estimated_amount'),
            ])
            ->sortBy(fn ($row) => $row[0])
            ->values();

        // Ligne de total consolidée.
        $total = [
            'TOTAL',
            $needs->count(),
            (float) $needs->sum('estimated_amount'),
            (float) $needs->where('pap_status', 'aligned')->sum('estimated_amount'),
            (float) $needs->where('pap_status', 'off_pap')->sum('estimated_amount'),
            (float) $needs->where('pap_status', 'mixed')->sum('estimated_amount'),
        ];

        return [
            'headers' => ['Structure', 'Nombre', 'Montant total', 'PAP', 'Hors-PAP', 'Mixte'],
            'rows' => $rows->push($total)->all(),
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Total besoins' => $needs->count(),
            ],
        ];
    }
}
