<?php

namespace App\Reports;

use App\Models\Commitment;
use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;

/**
 * État récapitulatif d'exécution des ENGAGEMENTS par structure (Lot 9). Consolide, par unité
 * organisationnelle du besoin rattaché, le montant NET engagé (total − dégagements), la part visée,
 * la part en cours de traitement et les dégagements. Les engagements annulés/rejetés/refusés au visa
 * sont exclus (sans effet budgétaire).
 */
class EngagementsConsolidationReport implements ReportInterface
{
    /** Statuts « visés » (l'écriture d'engagement est postée). */
    private const VISED = ['approved', 'reduced'];

    /** Statuts terminaux négatifs, exclus de la consolidation (aucun engagement effectif). */
    private const EXCLUDED = ['cancelled', 'rejected', 'visa_refused'];

    public function code(): string
    {
        return 'RPT-ENG-01';
    }

    public function title(): string
    {
        return 'Consolidation des engagements';
    }

    public function description(): string
    {
        return 'État d\'exécution des engagements par structure : montant net engagé, part visée, en cours et dégagements.';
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
        $commitments = Commitment::query()
            ->where('exercise_id', $exercise->id)
            ->whereNotIn('status', self::EXCLUDED)
            ->with('need.organizationUnit')
            ->get();

        $line = fn ($group, string $label): array => [
            $label,
            $group->count(),
            (float) $group->sum(fn ($c) => (float) $c->total_amount - (float) $c->reduced_amount),
            (float) $group->whereIn('status', self::VISED)->sum(fn ($c) => (float) $c->total_amount - (float) $c->reduced_amount),
            (float) $group->whereNotIn('status', self::VISED)->sum(fn ($c) => (float) $c->total_amount),
            (float) $group->sum(fn ($c) => (float) $c->reduced_amount),
        ];

        $rows = $commitments
            ->groupBy(fn ($c) => $c->need?->organization_unit_id ?? '—')
            ->map(fn ($group) => $line($group, $group->first()->need?->organizationUnit?->label ?? '— Non rattaché'))
            ->sortBy(fn ($row) => $row[0])
            ->values();

        $rows->push($line($commitments, 'TOTAL'));

        return [
            'headers' => ['Structure', 'Nombre', 'Engagé net', 'Visé', 'En cours', 'Dégagements'],
            'rows' => $rows->all(),
            'meta' => [
                'Exercice' => $exercise->fiscal_year,
                'Total engagements' => $commitments->count(),
                'Montant net engagé' => (float) $commitments->sum(fn ($c) => (float) $c->total_amount - (float) $c->reduced_amount),
                'Dégagements' => (float) $commitments->sum(fn ($c) => (float) $c->reduced_amount),
            ],
        ];
    }
}
