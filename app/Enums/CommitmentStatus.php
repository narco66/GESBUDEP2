<?php

namespace App\Enums;

/**
 * Vocabulaire canonique des statuts de l'engagement (labels & couleurs).
 *
 * La colonne `status` reste stockée/comparée comme chaîne (le composant partagé x-badge-statut et
 * les comparaisons littérales des services/vues en dépendent) ; cette énumération fournit la source
 * de vérité des libellés/couleurs et sera pleinement câblée à la machine à états au Lot 2.
 */
enum CommitmentStatus: string
{
    case Draft = 'draft';
    case ToProcess = 'to_process';
    case Incomplete = 'incomplete';
    case Reserved = 'reserved';
    case InControl = 'in_control';
    case Submitted = 'submitted';
    case BudgetControl = 'budget_control';
    case FinancialControl = 'financial_control';
    case AwaitingVisa = 'awaiting_visa';
    case VisaReserved = 'visa_reserved';
    case VisaRefused = 'visa_refused';
    case Returned = 'returned';
    case Vised = 'vised';
    case Approved = 'approved';
    case Accounted = 'accounted';
    case Transmitted = 'transmitted';
    case PartiallyLiquidated = 'partially_liquidated';
    case FullyLiquidated = 'fully_liquidated';
    case Suspended = 'suspended';
    case Rejected = 'rejected';
    case Reduced = 'reduced';
    case Released = 'released';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Closed = 'closed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::ToProcess => 'Engagement à traiter',
            self::Incomplete => 'Incomplet',
            self::Reserved => 'Réservé',
            self::InControl => 'En contrôle',
            self::Submitted => 'Soumis',
            self::BudgetControl => 'Contrôle budgétaire',
            self::FinancialControl => 'Contrôle financier',
            self::AwaitingVisa => 'En attente de visa',
            self::VisaReserved => 'Visa sous réserve',
            self::VisaRefused => 'Visa refusé',
            self::Returned => 'Retourné pour correction',
            self::Vised => 'Visé',
            self::Approved => 'Visé / approuvé',
            self::Accounted => 'Comptabilisé',
            self::Transmitted => 'Transmis à la liquidation',
            self::PartiallyLiquidated => 'Partiellement liquidé',
            self::FullyLiquidated => 'Totalement liquidé',
            self::Suspended => 'Suspendu',
            self::Rejected => 'Rejeté',
            self::Reduced => 'Réduit',
            self::Released => 'Dégagé',
            self::Cancelled => 'Annulé',
            self::Expired => 'Expiré',
            self::Closed => 'Clôturé',
            self::Archived => 'Archivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete => 'gray',
            self::ToProcess => 'blue',
            self::Reserved, self::InControl, self::Submitted, self::BudgetControl,
            self::FinancialControl, self::AwaitingVisa => 'orange',
            self::VisaReserved, self::Returned, self::Suspended => 'yellow',
            self::Vised, self::Approved, self::Accounted, self::Transmitted,
            self::PartiallyLiquidated, self::FullyLiquidated => 'green',
            self::VisaRefused, self::Rejected, self::Cancelled, self::Expired => 'red',
            self::Reduced, self::Released, self::Closed, self::Archived => 'slate',
        };
    }
}
