<?php

namespace App\Services\Monitoring;

use App\Enums\AnomalyStatus;
use App\Enums\DifferenceStatus;
use App\Models\Alert;
use App\Models\Anomaly;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Services\Security\OrganizationScopeService;

/**
 * Module « Reporting/Tableaux de bord » — Lot 7. Consolide le TABLEAU DE BORD DES RISQUES (§28.6) à
 * partir de ce que produit le module : anomalies critiques ouvertes, écarts de rapprochement non
 * résolus, alertes actives, doubles paiements potentiels, dossiers bloqués et dépassements budgétaires.
 * Tout est agrégé depuis les sources dans le périmètre de l'utilisateur (anti-IDOR).
 */
class RiskDashboardService
{
    public function __construct(
        private readonly OrganizationScopeService $scope,
        private readonly DelayMonitoringService $delays,
        private readonly BudgetReconciliationService $budgetReconciliation,
    ) {}

    /**
     * Synthèse des risques pour l'exercice courant (compteurs + répartitions).
     *
     * @return array<string, mixed>
     */
    public function overview(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();

        $anomalies = $this->scope->scopeMonitoring(Anomaly::query());
        $differences = $this->scope->scopeMonitoring(ReconciliationDifference::query());
        $alerts = $this->scope->scopeMonitoring(Alert::query());

        $openAnomalies = (clone $anomalies)->whereIn('status', AnomalyStatus::OPEN);
        $openDifferences = (clone $differences)->whereIn('status', DifferenceStatus::OPEN);
        $activeAlerts = (clone $alerts)->whereNotIn('status', ['resolved', 'closed']);

        // Dépassements budgétaires (sans persistance) — mesure à la volée.
        $overruns = $this->budgetReconciliation->budgetExecution($exercise, false);

        return [
            'anomalies_open' => (clone $openAnomalies)->count(),
            'anomalies_critical' => (clone $openAnomalies)->where('severity', 'critical')->count(),
            'anomalies_by_severity' => (clone $openAnomalies)->selectRaw('severity, count(*) as total')->groupBy('severity')->pluck('total', 'severity')->map(fn ($v) => (int) $v)->all(),
            'differences_open' => (clone $openDifferences)->count(),
            'differences_critical' => (clone $openDifferences)->where('severity', 'critical')->count(),
            'double_payments' => (clone $openDifferences)->where('reconciliation_type', 'order_payment')->where('difference_kind', 'over_amount')->count(),
            'alerts_active' => (clone $activeAlerts)->count(),
            'alerts_by_level' => (clone $activeAlerts)->selectRaw('level, count(*) as total')->groupBy('level')->pluck('total', 'level')->map(fn ($v) => (int) $v)->all(),
            'overdue' => $this->delays->overdue(30),
            'budget_overruns' => count($overruns),
            'budget_overrun_amount' => (float) collect($overruns)->sum(fn ($o) => (float) $o['observed_amount'] - (float) $o['expected_amount']),
        ];
    }

    /**
     * Les N risques les plus graves (anomalies + écarts ouverts), triés par gravité puis date.
     *
     * @return array<int, array<string, mixed>>
     */
    public function topRisks(?Exercise $exercise = null, int $limit = 10): array
    {
        $rank = ['critical' => 4, 'high' => 3, 'medium' => 2, 'low' => 1, 'information' => 0];

        $anomalies = $this->scope->scopeMonitoring(Anomaly::query())
            ->whereIn('status', AnomalyStatus::OPEN)
            ->get()
            ->map(fn (Anomaly $a) => [
                'kind' => 'Anomalie', 'reference' => $a->reference, 'severity' => $a->severity,
                'label' => $a->title, 'date' => $a->detected_at, 'route' => 'suivi.anomalies',
            ]);

        $differences = $this->scope->scopeMonitoring(ReconciliationDifference::query())
            ->whereIn('status', DifferenceStatus::OPEN)
            ->get()
            ->map(fn (ReconciliationDifference $d) => [
                'kind' => 'Écart', 'reference' => $d->reference, 'severity' => $d->severity,
                'label' => $d->description, 'date' => $d->detected_at, 'route' => 'suivi.rapprochements',
            ]);

        return $anomalies->concat($differences)
            ->sortByDesc(fn ($r) => [$rank[$r['severity']] ?? 0, optional($r['date'])->timestamp ?? 0])
            ->take($limit)
            ->values()
            ->all();
    }
}
