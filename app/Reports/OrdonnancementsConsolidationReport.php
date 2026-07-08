<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Models\PaymentOrder;
use App\Reports\Contracts\ReportInterface;

/**
 * État d'exécution des ORDONNANCEMENTS par structure (Lot 9). Consolide, par unité organisationnelle
 * du besoin d'origine, le montant ordonnancé, la part émise, la part prise en charge par le comptable
 * et la part payée. Les ordonnancements annulés/rejetés/rectifiés/réémis (remplacés) sont exclus, afin
 * de refléter les seuls ordres actifs (pas de double compte).
 */
class OrdonnancementsConsolidationReport implements ReportInterface
{
    /** Ordonnancements exclus du cumul (terminaux négatifs ou remplacés). */
    private const EXCLUDED = ['cancelled', 'rejected', 'visa_refused', 'rejected_by_accountant', 'returned_by_accountant', 'rectified', 'reissued'];

    /** Émis et aval. */
    private const ISSUED = ['issued', 'transmitted', 'received', 'accounting_control', 'taken_charge', 'partially_paid', 'fully_paid', 'paid', 'executed'];

    /** Pris en charge et aval. */
    private const TAKEN_CHARGE = ['taken_charge', 'partially_paid', 'fully_paid', 'paid', 'executed'];

    /** Payés. */
    private const PAID = ['partially_paid', 'fully_paid', 'paid', 'executed'];

    public function code(): string
    {
        return 'RPT-ORD-01';
    }

    public function title(): string
    {
        return 'Consolidation des ordonnancements';
    }

    public function description(): string
    {
        return 'État des ordonnancements par structure : montant ordonnancé, émis, pris en charge et payé.';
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
        $orders = PaymentOrder::query()
            ->where('exercise_id', $exercise->id)
            ->whereNotIn('status', self::EXCLUDED)
            ->with('liquidation.commitment.need.organizationUnit')
            ->get();

        $sumIn = fn ($group, array $statuses): float => (float) $group->whereIn('status', $statuses)->sum('ordered_amount');

        $line = fn ($group, string $label): array => [
            $label,
            $group->count(),
            (float) $group->sum('ordered_amount'),
            $sumIn($group, self::ISSUED),
            $sumIn($group, self::TAKEN_CHARGE),
            $sumIn($group, self::PAID),
        ];

        $rows = $orders
            ->groupBy(fn ($o) => $o->liquidation?->commitment?->need?->organization_unit_id ?? '—')
            ->map(fn ($group) => $line($group, $group->first()->liquidation?->commitment?->need?->organizationUnit?->label ?? '— Non rattaché'))
            ->sortBy(fn ($row) => $row[0])
            ->values();

        $rows->push($line($orders, 'TOTAL'));

        return [
            'headers' => ['Structure', 'Nombre', 'Ordonnancé', 'Émis', 'Pris en charge', 'Payé'],
            'rows' => $rows->all(),
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Total ordonnancements' => $orders->count(),
                'Montant ordonnancé' => (float) $orders->sum('ordered_amount'),
                'Pris en charge' => $orders->whereIn('status', self::TAKEN_CHARGE)->sum('ordered_amount'),
            ],
        ];
    }
}
