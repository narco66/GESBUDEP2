<?php

namespace App\Services\Expenditure;

use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;

/**
 * Analyse d'IMPACT d'une modification d'expression de besoins (Lot 3, §11). Calcule, à partir des
 * sources, l'exposition aval (réservé/engagé/liquidé/ordonnancé/payé), le MONTANT RÉDUCTIBLE
 * (validé − engagé), les modifications AUTORISÉES/INTERDITES et les validations à reprendre selon la
 * nature du changement. Lecture seule ; le résultat peut être FIGÉ dans le journal `need_modifications`.
 */
class NeedImpactAnalysisService
{
    /** Statuts de liquidation « validée » (repris de la chaîne). */
    private const LIQUIDATION_VALIDATED = ['validated', 'accounted', 'transmitted', 'partially_ordered', 'fully_ordered'];

    /** Champ modifié → nature de la modification. */
    private const CHANGE_FIELD_MAP = [
        'estimated_amount' => 'financial', 'lines' => 'financial', 'quantity' => 'financial',
        'unit_price' => 'financial', 'currency_id' => 'financial',
        'budget_line_id' => 'budget', 'pap_item_id' => 'pap',
        'organization_unit_id' => 'organizational',
        'subject' => 'administrative', 'justification' => 'administrative',
        'beneficiary' => 'administrative', 'desired_date' => 'administrative', 'observations' => 'administrative',
    ];

    /** Nature du changement → niveaux de validation à reprendre (§12). */
    private const VALIDATION_RESET = [
        'financial' => ['budget_control', 'financial_control'],
        'budget' => ['budget_control'],
        'pap' => ['pap_control'],
        'organizational' => ['hierarchy_control'],
        'administrative' => [],
    ];

    public function __construct(private readonly CommitmentService $commitments) {}

    /**
     * Analyse complète de l'impact aval d'un besoin.
     *
     * @return array<string, mixed>
     */
    public function analyze(Need $need): array
    {
        $commitments = $need->commitments()->whereNotIn('status', ['cancelled', 'rejected', 'visa_refused'])->get();
        $commitmentIds = $commitments->pluck('id');

        $committed = $this->commitments->committedAmount($need);
        $reserved = (float) $commitments->where('status', 'reserved')->sum('total_amount');

        $liquidations = Liquidation::query()->whereIn('commitment_id', $commitmentIds)->get();
        $liquidated = (float) $liquidations->whereIn('status', self::LIQUIDATION_VALIDATED)->sum('net_amount');
        $liquidationIds = $liquidations->pluck('id');

        $orders = PaymentOrder::query()->whereIn('liquidation_id', $liquidationIds)->whereNotIn('status', ['cancelled', 'rejected'])->get();
        $ordered = (float) $orders->sum('ordered_amount');

        $paid = (float) Payment::query()->whereIn('payment_order_id', $orders->pluck('id'))->whereNotIn('status', ['cancelled', 'rejected'])->sum('amount');

        $reference = (float) ($need->original_amount ?? $need->estimated_amount);
        $reducible = round(max(0.0, $reference - $committed), 4);

        $hasCommitment = $committed > 0 || $commitments->isNotEmpty();
        $hasLiquidation = $liquidated > 0 || $liquidations->isNotEmpty();
        $hasOrder = $orders->isNotEmpty();
        $hasPayment = $paid > 0;

        return [
            'estimated' => (float) $need->estimated_amount,
            'reference_amount' => $reference,
            'reserved' => $reserved,
            'committed' => $committed,
            'liquidated' => $liquidated,
            'ordered' => $ordered,
            'paid' => $paid,
            'reducible' => $reducible,
            'has_commitment' => $hasCommitment,
            'has_liquidation' => $hasLiquidation,
            'has_ordonnancement' => $hasOrder,
            'has_payment' => $hasPayment,
            'forbidden' => $this->forbidden($hasCommitment, $hasLiquidation, $hasPayment),
            'allowed' => $this->allowed($hasCommitment, $hasLiquidation, $hasPayment),
            'procedure' => $this->procedure($hasCommitment, $hasLiquidation, $hasPayment),
        ];
    }

    /** Montant réductible = montant validé (référence) − montant déjà engagé (§6.3). */
    public function reducibleAmount(Need $need): float
    {
        $reference = (float) ($need->original_amount ?? $need->estimated_amount);

        return round(max(0.0, $reference - $this->commitments->committedAmount($need)), 4);
    }

    /**
     * Détermine la nature d'un ensemble de champs modifiés.
     *
     * @param  array<int, string>  $fields
     * @return array<int, string>
     */
    public function classifyChange(array $fields): array
    {
        $types = [];
        foreach ($fields as $field) {
            $type = self::CHANGE_FIELD_MAP[$field] ?? 'administrative';
            $types[$type] = true;
        }

        return array_keys($types);
    }

    /**
     * Niveaux de validation à reprendre pour un ensemble de champs modifiés.
     *
     * @param  array<int, string>  $fields
     * @return array<int, string>
     */
    public function validationsToReset(array $fields): array
    {
        $reset = [];
        foreach ($this->classifyChange($fields) as $type) {
            $reset = array_merge($reset, self::VALIDATION_RESET[$type] ?? []);
        }

        return array_values(array_unique($reset));
    }

    /** @return array<int, array{item: string, reason: string}> */
    private function forbidden(bool $hasCommitment, bool $hasLiquidation, bool $hasPayment): array
    {
        $out = [];
        if ($hasPayment || $hasLiquidation) {
            $out[] = ['item' => 'Montant / imputation / bénéficiaire / PAP', 'reason' => 'Données reprises dans une liquidation ou un paiement — modification directe interdite.'];
        }
        if ($hasCommitment) {
            $out[] = ['item' => 'Réduction sous le montant engagé', 'reason' => 'Le montant ne peut pas être réduit sous le cumul déjà engagé.'];
            $out[] = ['item' => 'Imputation / rattachement PAP engagés', 'reason' => 'Repris dans un engagement — passer par une procédure modificative.'];
        }

        return $out;
    }

    /** @return array<int, string> */
    private function allowed(bool $hasCommitment, bool $hasLiquidation, bool $hasPayment): array
    {
        if (! $hasCommitment) {
            return ['Révision complète (nouvelle version)', 'Réduction', 'Annulation', 'Expression complémentaire'];
        }
        if (! $hasLiquidation && ! $hasPayment) {
            return ['Révision (nouvelle version)', 'Réduction du solde non engagé', 'Expression complémentaire', 'Engagement complémentaire'];
        }

        return ['Révision documentaire / administrative', 'Expression complémentaire'];
    }

    private function procedure(bool $hasCommitment, bool $hasLiquidation, bool $hasPayment): string
    {
        return match (true) {
            $hasPayment => 'Modification interdite en direct : régularisation ou annulation avec traitement des impacts (dégagement/contrepassation).',
            $hasLiquidation => 'Passer par une procédure modificative : réduction/dégagement, engagement complémentaire ou nouvelle expression.',
            $hasCommitment => 'Révision (nouvelle version), réduction du solde non engagé, ou engagement complémentaire.',
            default => 'Révision libre : création d\'une nouvelle version.',
        };
    }
}
