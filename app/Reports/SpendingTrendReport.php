<?php

namespace App\Reports;

use App\Models\Exercise;
use App\Reports\Contracts\ReportInterface;
use App\Services\Analytics\BiAnalyticsService;

class SpendingTrendReport implements ReportInterface
{
    public function __construct(private readonly BiAnalyticsService $analytics) {}

    public function code(): string
    {
        return 'RPT-BI-01';
    }

    public function title(): string
    {
        return 'Tendances de dépense (BI)';
    }

    public function description(): string
    {
        return 'Analyse mensuelle des paiements, top fournisseurs et exécution par source de financement.';
    }

    public function category(): string
    {
        return 'analytics';
    }

    public function permission(): string
    {
        return 'bi.view';
    }

    public function generate(Exercise $exercise): array
    {
        $monthly = $this->analytics->monthlyPaymentTrend($exercise);
        $partners = $this->analytics->topThirdParties($exercise, 10);
        $sources = $this->analytics->executionByFundingSource($exercise);

        $rows = [];
        foreach ($monthly as $m) {
            $rows[] = [$m['label'], number_format($m['amount'], 0, ',', ' '), $m['count']];
        }

        return [
            'headers' => ['Mois', 'Montant payé (FCFA)', 'Nb paiements'],
            'rows' => $rows,
            'meta' => [
                'top_partners' => $partners,
                'by_funding_source' => $sources,
            ],
        ];
    }
}
