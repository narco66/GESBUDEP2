<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Models\Liquidation;
use App\Reports\Contracts\ReportInterface;

/**
 * État d'exécution des LIQUIDATIONS par structure (Lot 9). Consolide, par unité organisationnelle du
 * besoin d'origine, le montant brut, les retenues (TVA + retenues + pénalités), le net à payer et la
 * part validée. Les liquidations rejetées/annulées/rectifiées (remplacées) sont exclues.
 */
class LiquidationsConsolidationReport implements ReportInterface
{
    private const VALIDATED = ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered'];

    private const EXCLUDED = ['rejected', 'cancelled', 'rectified'];

    public function code(): string
    {
        return 'RPT-LIQ-01';
    }

    public function title(): string
    {
        return 'Consolidation des liquidations';
    }

    public function description(): string
    {
        return 'État des liquidations par structure : montant brut, retenues, net à payer et part validée.';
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
        $liquidations = Liquidation::query()
            ->where('exercise_id', $exercise->id)
            ->whereNotIn('status', self::EXCLUDED)
            ->with('commitment.need.organizationUnit')
            ->get();

        $retenues = fn ($l): float => (float) $l->taxes_amount + (float) $l->deductions_amount + (float) $l->penalties_amount;

        $line = fn ($group, string $label): array => [
            $label,
            $group->count(),
            (float) $group->sum('gross_amount'),
            (float) $group->sum(fn ($l) => $retenues($l)),
            (float) $group->sum('net_amount'),
            (float) $group->whereIn('status', self::VALIDATED)->sum('net_amount'),
        ];

        $rows = $liquidations
            ->groupBy(fn ($l) => $l->commitment?->need?->organization_unit_id ?? '—')
            ->map(fn ($group) => $line($group, $group->first()->commitment?->need?->organizationUnit?->label ?? '— Non rattaché'))
            ->sortBy(fn ($row) => $row[0])
            ->values();

        $rows->push($line($liquidations, 'TOTAL'));

        return [
            'headers' => ['Structure', 'Nombre', 'Brut', 'Retenues', 'Net à payer', 'Validé (net)'],
            'rows' => $rows->all(),
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Total liquidations' => $liquidations->count(),
                'Net à payer' => (float) $liquidations->sum('net_amount'),
                'Retenues' => (float) $liquidations->sum(fn ($l) => $retenues($l)),
            ],
        ];
    }
}
