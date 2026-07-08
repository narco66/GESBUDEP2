<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;
use App\Services\Monitoring\ExpenditureChainMonitoringService;

/**
 * RPT-SUIVI-01 — Situation de suivi de la chaîne de la dépense (§31). Nombre de dossiers/pièces par
 * étape, calculé depuis les sources via le service de suivi. Opérationnel.
 */
class ChainMonitoringReport implements ReportInterface
{
    public function __construct(private readonly ExpenditureChainMonitoringService $monitoring) {}

    public function code(): string
    {
        return 'RPT-SUIVI-01';
    }

    public function title(): string
    {
        return 'Situation de suivi de la chaîne';
    }

    public function description(): string
    {
        return 'Nombre de dossiers/pièces par étape de la chaîne de la dépense.';
    }

    public function category(): string
    {
        return 'suivi';
    }

    public function permission(): string
    {
        return 'monitoring.view';
    }

    public function generate(Exercise $exercise): array
    {
        $labels = [
            'need' => 'Expressions de besoins', 'commitment' => 'Engagements', 'liquidation' => 'Liquidations',
            'payment_order' => 'Ordonnancements', 'payment' => 'Paiements',
        ];
        $pipeline = $this->monitoring->pipelineByStatus(null);

        $rows = [];
        $total = 0;
        foreach ($labels as $key => $label) {
            $count = array_sum($pipeline[$key] ?? []);
            $total += $count;
            $rows[] = [$label, $count];
        }
        $rows[] = ['TOTAL', $total];

        return [
            'headers' => ['Étape', 'Nombre de dossiers'],
            'rows' => $rows,
            'meta' => ['Total pièces suivies' => $total],
        ];
    }
}
