<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Models\Payment;
use App\Reports\Contracts\ReportInterface;

/**
 * État d'exécution des PAIEMENTS par structure (Lot 9). Consolide, par unité organisationnelle du
 * besoin d'origine, le nombre de paiements, le montant net payé, les retenues et la part rapprochée.
 * Les paiements annulés/rejetés/régularisés (remplacés) sont exclus afin de refléter les seuls
 * décaissements actifs (pas de double compte).
 */
class PaymentsConsolidationReport implements ReportInterface
{
    /** Paiements exclus du cumul (non exécutés / annulés / rejetés / remplacés). */
    private const EXCLUDED = ['draft', 'in_preparation', 'pending', 'submitted', 'awaiting_treasury', 'scheduled',
        'validated', 'signed', 'in_signature', 'cancelled', 'rejected', 'rejected_by_bank', 'suspended', 'regularized'];

    /** Statuts exécutés (comptent dans le payé). */
    private const PAID = ['executed', 'partially_executed', 'in_accounting', 'accounted', 'in_reconciliation',
        'reconciled', 'partially_paid', 'fully_paid', 'paid'];

    public function code(): string
    {
        return 'RPT-PAY-01';
    }

    public function title(): string
    {
        return 'Consolidation des paiements';
    }

    public function description(): string
    {
        return 'État des paiements par structure : nombre, montant net payé, retenues et part rapprochée.';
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
        $payments = Payment::query()
            ->where('exercise_id', $exercise->id)
            ->whereNotIn('status', self::EXCLUDED)
            ->with('paymentOrder.liquidation.commitment.need.organizationUnit')
            ->get();

        $line = fn ($group, string $label): array => [
            $label,
            $group->count(),
            (float) $group->whereIn('status', self::PAID)->sum('amount'),
            (float) $group->sum('withholdings_amount'),
            (float) $group->where('status', 'reconciled')->sum('amount'),
        ];

        $rows = $payments
            ->groupBy(fn ($p) => $p->paymentOrder?->liquidation?->commitment?->need?->organization_unit_id ?? '—')
            ->map(fn ($group) => $line($group, $group->first()->paymentOrder?->liquidation?->commitment?->need?->organizationUnit?->label ?? '— Non rattaché'))
            ->sortBy(fn ($row) => $row[0])
            ->values();

        $rows->push($line($payments, 'TOTAL'));

        return [
            'headers' => ['Structure', 'Nombre', 'Net payé', 'Retenues', 'Rapproché'],
            'rows' => $rows->all(),
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Total paiements' => $payments->count(),
                'Net payé' => (float) $payments->whereIn('status', self::PAID)->sum('amount'),
                'Rapproché' => (float) $payments->where('status', 'reconciled')->sum('amount'),
            ],
        ];
    }
}
