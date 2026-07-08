<?php

namespace App\Services\Monitoring;

use App\Models\Budget;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\PaymentOrder;
use App\Services\Budget\BudgetLedgerService;

/**
 * Module « Suivi » — Lot 3. Situation d'exécution BUDGÉTAIRE consolidée (§6) : réservé, engagé, liquidé,
 * ordonnancé, payé, disponible, RESTES (à engager/liquider/ordonnancer/payer) et TAUX de passage entre
 * étapes. Réutilise `BudgetLedgerService` (source unique double-entrée) pour révisé/engagé/payé ; le
 * liquidé et l'ordonnancé — absents du grand livre — sont dérivés des modèles Liquidation/PaymentOrder.
 * Aucune donnée dupliquée.
 */
class BudgetMonitoringService
{
    public function __construct(private readonly BudgetLedgerService $ledger) {}

    /**
     * Situation globale d'un exercice (PAP + hors-PAP), avec restes et taux.
     *
     * @return array<string, mixed>
     */
    public function situation(?Exercise $exercise = null): array
    {
        $exercise = $exercise ?? Exercise::current();

        $split = ['revised' => 0.0, 'engaged' => 0.0, 'paid' => 0.0, 'reserved' => 0.0, 'available' => 0.0];
        $liquidated = 0.0;
        $ordered = 0.0;

        if ($exercise) {
            $version = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first()?->currentVersion;
            if ($version) {
                $totals = $this->ledger->partitionedTotals($version->id)['global'];
                $split = array_merge($split, array_intersect_key($totals, $split));
            }

            $liquidated = (float) Liquidation::query()
                ->where('exercise_id', $exercise->id)
                ->where('status', 'validated')
                ->sum('net_amount');

            $ordered = (float) PaymentOrder::query()
                ->where('exercise_id', $exercise->id)
                ->whereIn('status', ['transmitted', 'issued', 'taken_charge', 'paid', 'executed'])
                ->sum('ordered_amount');
        }

        $revised = (float) $split['revised'];
        $engaged = (float) $split['engaged'];
        $paid = (float) $split['paid'];

        return [
            'revised' => $revised,
            'reserved' => (float) $split['reserved'],
            'engaged' => $engaged,
            'liquidated' => $liquidated,
            'ordered' => $ordered,
            'paid' => $paid,
            'available' => (float) $split['available'],
            // Restes à … (chaque étape par rapport à la précédente).
            'reste_a_engager' => max(0, $revised - $engaged),
            'reste_a_liquider' => max(0, $engaged - $liquidated),
            'reste_a_ordonnancer' => max(0, $liquidated - $ordered),
            'reste_a_payer' => max(0, $ordered - $paid),
            // Taux de passage entre étapes (dénominateur = étape précédente).
            'taux_engagement' => $this->rate($engaged, $revised),
            'taux_liquidation' => $this->rate($liquidated, $engaged),
            'taux_ordonnancement' => $this->rate($ordered, $liquidated),
            'taux_paiement' => $this->rate($paid, $ordered),
            'taux_execution' => $this->rate($paid, $revised),
        ];
    }

    private function rate(float $numerator, float $denominator): float
    {
        return $denominator > 0 ? round(($numerator / $denominator) * 100, 2) : 0.0;
    }
}
