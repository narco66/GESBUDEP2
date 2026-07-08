<?php

namespace App\Reports;

use App\Enums\ThirdPartyStatus;
use App\Models\Exercise;
use App\Models\ThirdParty;
use App\Reports\Contracts\ReportInterface;
use Illuminate\Support\Str;

/**
 * État de synthèse du RÉFÉRENTIEL DES TIERS (Lot 9). Consolide, par type de tiers, le nombre total,
 * la part éligible (validé/actif/qualifié), les tiers bloqués, ceux à risque élevé/critique et ceux
 * dont au moins une pièce documentaire est expirée. Référentiel global (indépendant de l'exercice).
 */
class ThirdPartiesConsolidationReport implements ReportInterface
{
    public function code(): string
    {
        return 'RPT-TIERS-01';
    }

    public function title(): string
    {
        return 'Consolidation des tiers';
    }

    public function description(): string
    {
        return 'État du référentiel des tiers par type : total, éligibles, bloqués, à risque, pièces expirées.';
    }

    public function category(): string
    {
        return 'referentiel';
    }

    public function permission(): string
    {
        return 'tiers.view';
    }

    public function generate(Exercise $exercise): array
    {
        $tiers = ThirdParty::query()
            ->withCount(['documents as expired_documents_count' => fn ($q) => $q->where('status', 'expired')])
            ->get();

        $line = fn ($group, string $label): array => [
            $label,
            $group->count(),
            $group->whereIn('status', ThirdPartyStatus::ELIGIBLE)->count(),
            $group->where('status', 'blocked')->count(),
            $group->whereIn('risk_level', ['high', 'critical'])->count(),
            $group->where('expired_documents_count', '>', 0)->count(),
        ];

        $rows = $tiers
            ->groupBy('type')
            ->map(fn ($group, $type) => $line($group, Str::of((string) $type)->headline()->toString()))
            ->sortBy(fn ($row) => $row[0])
            ->values();

        $rows->push($line($tiers, 'TOTAL'));

        return [
            'headers' => ['Type', 'Nombre', 'Éligibles', 'Bloqués', 'À risque', 'Pièces expirées'],
            'rows' => $rows->all(),
            'meta' => [
                'Total tiers' => $tiers->count(),
                'Éligibles' => $tiers->whereIn('status', ThirdPartyStatus::ELIGIBLE)->count(),
                'Bloqués' => $tiers->where('status', 'blocked')->count(),
            ],
        ];
    }
}
