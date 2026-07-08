<?php

namespace App\Services\Monitoring;

use App\Enums\DifferenceStatus;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;

/**
 * Module « Anomalies » — Lot 6 (§46). Détection AUTOMATIQUE : escalade les ÉCARTS de rapprochement
 * ouverts et significatifs (gravité élevée/critique) en ANOMALIES qualifiées, en les rattachant à leur
 * écart d'origine (drill-up). Idempotent (aucune anomalie ouverte dupliquée). Chaque écart conserve un
 * lien `anomaly_id` vers l'anomalie créée.
 */
class AnomalyDetectionService
{
    public function __construct(private readonly AnomalyService $anomalies) {}

    /**
     * Escalade les écarts significatifs en anomalies. Retourne le nombre d'anomalies nouvellement créées.
     */
    public function scan(?Exercise $exercise = null, ?string $userId = null): int
    {
        $exercise = $exercise ?? Exercise::current();
        $created = 0;

        $differences = ReconciliationDifference::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->whereIn('status', DifferenceStatus::OPEN)
            ->whereIn('severity', ['high', 'critical'])
            ->get();

        foreach ($differences as $difference) {
            $anomaly = $this->anomalies->open([
                'category' => $this->categoryFor($difference->reconciliation_type),
                'severity' => $difference->severity,
                'source' => 'auto:reconciliation',
                'title' => 'Écart de rapprochement '.$difference->reference,
                'description' => $difference->description,
                'entity_type' => 'ReconciliationDifference',
                'entity_id' => $difference->id,
                'organization_unit_id' => $difference->organization_unit_id,
                'amount' => $difference->difference_amount,
                'exercise_id' => $difference->exercise_id,
            ], $userId);

            if ($anomaly->wasRecentlyCreated) {
                $created++;
            }

            if (! $difference->anomaly_id) {
                $difference->update(['anomaly_id' => $anomaly->id]);
            }
        }

        return $created;
    }

    private function categoryFor(string $reconciliationType): string
    {
        return match ($reconciliationType) {
            'payment_bank' => 'bank',
            'payment_accounting' => 'accounting',
            'budget_execution' => 'budgetary',
            'pap_budget' => 'pap',
            default => 'financial',
        };
    }
}
