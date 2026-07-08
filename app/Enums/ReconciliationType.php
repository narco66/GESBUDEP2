<?php

namespace App\Enums;

/**
 * Types de rapprochement supportés par le module (§12). Chaque type compare deux sources de la chaîne
 * ou des référentiels. Stocké comme chaîne ; les rapprochements eux-mêmes sont CALCULÉS depuis les
 * sources (cadrage : persistance ciblée) — seuls les écarts détectés sont persistés.
 */
enum ReconciliationType: string
{
    case NeedCommitment = 'need_commitment';
    case CommitmentLiquidation = 'commitment_liquidation';
    case LiquidationOrder = 'liquidation_order';
    case OrderPayment = 'order_payment';
    case PaymentBank = 'payment_bank';
    case PaymentAccounting = 'payment_accounting';
    case BudgetExecution = 'budget_execution';
    case PapBudget = 'pap_budget';
    case WithholdingReversal = 'withholding_reversal';
    case AdvanceRecovery = 'advance_recovery';
    case ContractPayment = 'contract_payment';

    public function label(): string
    {
        return match ($this) {
            self::NeedCommitment => 'Besoin ↔ Engagement',
            self::CommitmentLiquidation => 'Engagement ↔ Liquidation',
            self::LiquidationOrder => 'Liquidation ↔ Ordonnancement',
            self::OrderPayment => 'Ordonnancement ↔ Paiement',
            self::PaymentBank => 'Paiement ↔ Banque',
            self::PaymentAccounting => 'Paiement ↔ Comptabilité',
            self::BudgetExecution => 'Budget ↔ Exécution',
            self::PapBudget => 'PAP ↔ Budget',
            self::WithholdingReversal => 'Retenues ↔ Reversements',
            self::AdvanceRecovery => 'Avances ↔ Récupérations',
            self::ContractPayment => 'Contrats ↔ Paiements',
        };
    }
}
