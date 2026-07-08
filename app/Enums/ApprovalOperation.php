<?php

namespace App\Enums;

/**
 * Type d'OPÉRATION soumise à un plafond d'autorisation (Lot 4, §28 du prompt habilitations). Chaque
 * maillon de la chaîne de la dépense peut porter des plafonds distincts (un engagement, une liquidation,
 * un ordonnancement, un paiement, un marché). `Any` = plafond transversal appliqué à toute opération.
 * Stocké comme chaîne sur `approval_limits.operation`.
 */
enum ApprovalOperation: string
{
    case Need = 'need';
    case Commitment = 'commitment';
    case Liquidation = 'liquidation';
    case PaymentOrder = 'payment_order';
    case Payment = 'payment';
    case Contract = 'contract';
    case Any = 'any';

    public function label(): string
    {
        return match ($this) {
            self::Need => 'Expression de besoin',
            self::Commitment => 'Engagement',
            self::Liquidation => 'Liquidation',
            self::PaymentOrder => 'Ordonnancement',
            self::Payment => 'Paiement',
            self::Contract => 'Marché / convention',
            self::Any => 'Toute opération',
        };
    }
}
