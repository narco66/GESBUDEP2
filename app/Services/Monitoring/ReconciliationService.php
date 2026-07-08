<?php

namespace App\Services\Monitoring;

use App\Enums\ReconciliationType;
use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\PaymentOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * Module « Rapprochement » — Lot 4. Moteur de rapprochement ÉTAPE ↔ ÉTAPE de la chaîne (§13-16). Les
 * rapprochements sont CALCULÉS depuis les sources (cadrage : aucune duplication) ; SEULS les ÉCARTS
 * détectés sont persistés dans `reconciliation_differences` (avec cycle de vie), de façon idempotente
 * (pas de doublon d'écart ouvert au ré-exécution). Détecte : besoin non engagé, engagement orphelin ou
 * supérieur au besoin, liquidation orpheline/supérieure à l'engagement, ordonnancement supérieur à la
 * liquidation ou à bénéficiaire divergent, mandat non payé, paiement supérieur au mandat, etc.
 */
class ReconciliationService
{
    public function __construct(private readonly ReconciliationDifferenceRecorder $recorder) {}

    private const TOLERANCE = 0.01;

    /** Statuts de liquidation « validée ». */
    private const LIQUIDATION_VALIDATED = ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered'];

    /** Statuts d'ordonnancement « pris en charge / transmis ». */
    private const ORDER_CHARGED = ['transmitted', 'issued', 'received', 'taken_charge', 'partially_paid', 'fully_paid', 'paid', 'executed'];

    /**
     * Exécute tous les rapprochements de la chaîne et persiste les écarts. Retourne le nombre d'écarts
     * (nouveaux) par type.
     *
     * @return array<string, int>
     */
    public function runAll(?Exercise $exercise = null, bool $persist = true): array
    {
        $exercise = $exercise ?? Exercise::current();

        return [
            'need_commitment' => count($this->needCommitment($exercise, $persist)),
            'commitment_liquidation' => count($this->commitmentLiquidation($exercise, $persist)),
            'liquidation_order' => count($this->liquidationOrder($exercise, $persist)),
            'order_payment' => count($this->orderPayment($exercise, $persist)),
        ];
    }

    /**
     * Rapprochement Besoin ↔ Engagement (§13).
     *
     * @return array<int, array<string, mixed>>
     */
    public function needCommitment(?Exercise $exercise = null, bool $persist = true): array
    {
        $gaps = [];
        $needs = Need::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with('commitments')
            ->get();

        foreach ($needs as $need) {
            $committed = (float) $need->commitments->whereNotIn('status', ['cancelled', 'rejected', 'released'])->sum('net_amount');
            $estimated = (float) $need->estimated_amount;

            if (in_array($need->status, ['approved', 'reserved', 'transformed'], true) && $need->commitments->isEmpty()) {
                $gaps[] = $this->record(ReconciliationType::NeedCommitment, 'missing_downstream', $need, null, $estimated, 0.0, 'medium', 'Besoin validé non engagé.', $need->organization_unit_id, $exercise, $persist);
            } elseif ($committed > $estimated + self::TOLERANCE) {
                $gaps[] = $this->record(ReconciliationType::NeedCommitment, 'over_amount', $need, null, $estimated, $committed, 'high', 'Engagement supérieur au besoin.', $need->organization_unit_id, $exercise, $persist);
            }
        }

        foreach (Commitment::query()->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))->whereNull('need_id')->get() as $commitment) {
            $gaps[] = $this->record(ReconciliationType::NeedCommitment, 'orphan', $commitment, null, 0.0, (float) $commitment->net_amount, 'high', 'Engagement sans besoin.', null, $exercise, $persist);
        }

        return array_filter($gaps);
    }

    /**
     * Rapprochement Engagement ↔ Liquidation (§14).
     *
     * @return array<int, array<string, mixed>>
     */
    public function commitmentLiquidation(?Exercise $exercise = null, bool $persist = true): array
    {
        $gaps = [];
        $commitments = Commitment::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with(['liquidations', 'need'])
            ->get();

        foreach ($commitments as $commitment) {
            $liquidated = (float) $commitment->liquidations->whereIn('status', self::LIQUIDATION_VALIDATED)->sum('net_amount');

            if ($liquidated > (float) $commitment->net_amount + self::TOLERANCE) {
                $gaps[] = $this->record(ReconciliationType::CommitmentLiquidation, 'over_amount', $commitment, null, (float) $commitment->net_amount, $liquidated, 'high', 'Liquidation supérieure à l\'engagement.', $commitment->need?->organization_unit_id, $exercise, $persist);
            }
        }

        foreach (Liquidation::query()->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))->whereNull('commitment_id')->get() as $liquidation) {
            $gaps[] = $this->record(ReconciliationType::CommitmentLiquidation, 'orphan', $liquidation, null, 0.0, (float) $liquidation->net_amount, 'high', 'Liquidation sans engagement.', null, $exercise, $persist);
        }

        return array_filter($gaps);
    }

    /**
     * Rapprochement Liquidation ↔ Ordonnancement (§15).
     *
     * @return array<int, array<string, mixed>>
     */
    public function liquidationOrder(?Exercise $exercise = null, bool $persist = true): array
    {
        $gaps = [];
        $liquidations = Liquidation::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with(['paymentOrders', 'commitment.need'])
            ->get();

        foreach ($liquidations as $liquidation) {
            $ordered = (float) $liquidation->paymentOrders->whereNotIn('status', ['cancelled', 'rejected'])->sum('ordered_amount');
            $orgUnit = $liquidation->commitment?->need?->organization_unit_id;

            if ($ordered > (float) $liquidation->net_amount + self::TOLERANCE) {
                $gaps[] = $this->record(ReconciliationType::LiquidationOrder, 'over_amount', $liquidation, null, (float) $liquidation->net_amount, $ordered, 'high', 'Ordonnancement supérieur à la liquidation.', $orgUnit, $exercise, $persist);
            }

            // Bénéficiaire divergent entre l'ordonnancement et l'engagement d'origine.
            $expectedBeneficiary = $liquidation->commitment?->third_party_id;
            foreach ($liquidation->paymentOrders as $order) {
                if ($expectedBeneficiary && $order->third_party_id && $order->third_party_id !== $expectedBeneficiary) {
                    $gaps[] = $this->record(ReconciliationType::LiquidationOrder, 'beneficiary_mismatch', $order, $liquidation, 0.0, 0.0, 'high', 'Bénéficiaire de l\'ordonnancement différent de l\'engagement.', $orgUnit, $exercise, $persist);
                }
            }
        }

        return array_filter($gaps);
    }

    /**
     * Rapprochement Ordonnancement ↔ Paiement (§16).
     *
     * @return array<int, array<string, mixed>>
     */
    public function orderPayment(?Exercise $exercise = null, bool $persist = true): array
    {
        $gaps = [];
        $orders = PaymentOrder::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->with(['payments', 'liquidation.commitment.need'])
            ->get();

        foreach ($orders as $order) {
            $paid = (float) $order->payments->whereNotIn('status', ['cancelled', 'rejected'])->sum('amount');
            $mandate = (float) ($order->net_amount ?: $order->ordered_amount);
            $orgUnit = $order->liquidation?->commitment?->need?->organization_unit_id;

            if ($paid > $mandate + self::TOLERANCE) {
                $gaps[] = $this->record(ReconciliationType::OrderPayment, 'over_amount', $order, null, $mandate, $paid, 'critical', 'Paiement supérieur au mandat (double paiement potentiel).', $orgUnit, $exercise, $persist);
            } elseif (in_array($order->status, self::ORDER_CHARGED, true) && $paid <= self::TOLERANCE) {
                $gaps[] = $this->record(ReconciliationType::OrderPayment, 'missing_downstream', $order, null, $mandate, 0.0, 'medium', 'Mandat pris en charge non payé.', $orgUnit, $exercise, $persist);
            }
        }

        return array_filter($gaps);
    }

    /**
     * Enregistre (idempotent) un écart. Retourne l'écart sous forme de tableau, ou null si un écart
     * ouvert identique existe déjà (au ré-exécution).
     *
     * @return array<string, mixed>|null
     */
    private function record(ReconciliationType $type, string $kind, Model $left, ?Model $right, float $expected, float $observed, string $severity, string $description, ?string $orgUnitId, ?Exercise $exercise, bool $persist): ?array
    {
        return $this->recorder->record(
            $type, $kind,
            class_basename($left), $left->id,
            $right ? class_basename($right) : null, $right?->id,
            $expected, $observed, $severity, $description, $orgUnitId, $exercise, $persist
        );
    }
}
