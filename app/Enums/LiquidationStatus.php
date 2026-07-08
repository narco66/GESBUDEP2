<?php

namespace App\Enums;

/**
 * Vocabulaire canonique des statuts de la liquidation (labels & couleurs), harmonisé sur la
 * description cible (≈ 39 statuts). La colonne `status` reste stockée/comparée comme chaîne (le
 * composant partagé x-badge-statut et les comparaisons littérales en dépendent) ; cette énumération
 * fournit la source de vérité des libellés/couleurs. Les valeurs existantes (draft, service_done,
 * in_control, validated, rejected) sont conservées pour préserver les données et les tests.
 */
enum LiquidationStatus: string
{
    case Draft = 'draft';
    case Incomplete = 'incomplete';
    case AwaitingInvoice = 'awaiting_invoice';
    case InvoiceRegistered = 'invoice_registered';
    case AwaitingDelivery = 'awaiting_delivery';
    case InReception = 'in_reception';
    case ReceptionProvisional = 'reception_provisional';
    case ReceptionReserves = 'reception_reserves';
    case ReceptionFinal = 'reception_final';
    case DeliveryRejected = 'delivery_rejected';
    case ServicePending = 'service_pending';
    case ServiceDone = 'service_done';
    case ServiceCertified = 'service_certified';
    case InPreparation = 'in_preparation';
    case InReconciliation = 'in_reconciliation';
    case InCalculation = 'in_calculation';
    case AwaitingCompletion = 'awaiting_completion';
    case Returned = 'returned';
    case Resubmitted = 'resubmitted';
    case Submitted = 'submitted';
    case TechnicalControl = 'technical_control';
    case AdminControl = 'in_control';
    case FinancialControl = 'financial_control';
    case AwaitingVisa = 'awaiting_visa';
    case VisaGranted = 'visa_granted';
    case VisaReserved = 'visa_reserved';
    case VisaRefused = 'visa_refused';
    case InApproval = 'in_approval';
    case Validated = 'validated';
    case Accounted = 'accounted';
    case Transmitted = 'transmitted';
    case PartiallyOrdered = 'partially_ordered';
    case FullyOrdered = 'fully_ordered';
    case Suspended = 'suspended';
    case Rejected = 'rejected';
    case Rectified = 'rectified';
    case Cancelled = 'cancelled';
    case Closed = 'closed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Incomplete => 'Incomplet',
            self::AwaitingInvoice => 'En attente de facture',
            self::InvoiceRegistered => 'Facture enregistrée',
            self::AwaitingDelivery => 'En attente de livraison',
            self::InReception => 'En réception',
            self::ReceptionProvisional => 'Réception provisoire',
            self::ReceptionReserves => 'Réception avec réserves',
            self::ReceptionFinal => 'Réception définitive',
            self::DeliveryRejected => 'Livraison rejetée',
            self::ServicePending => 'En constatation du service fait',
            self::ServiceDone => 'Service fait constaté',
            self::ServiceCertified => 'Service fait certifié',
            self::InPreparation => 'En préparation de liquidation',
            self::InReconciliation => 'En rapprochement',
            self::InCalculation => 'En calcul',
            self::AwaitingCompletion => 'En attente de complément',
            self::Returned => 'Retourné pour correction',
            self::Resubmitted => 'Resoumis',
            self::Submitted => 'Soumis',
            self::TechnicalControl => 'En contrôle technique',
            self::AdminControl => 'En contrôle administratif',
            self::FinancialControl => 'En contrôle financier',
            self::AwaitingVisa => 'En attente de visa',
            self::VisaGranted => 'Visa accordé',
            self::VisaReserved => 'Visa sous réserve',
            self::VisaRefused => 'Visa refusé',
            self::InApproval => 'En approbation',
            self::Validated => 'Approuvé / validé',
            self::Accounted => 'Liquidation comptabilisée',
            self::Transmitted => 'Transmis à l\'ordonnancement',
            self::PartiallyOrdered => 'Partiellement ordonnancé',
            self::FullyOrdered => 'Totalement ordonnancé',
            self::Suspended => 'Suspendu',
            self::Rejected => 'Rejeté',
            self::Rectified => 'Rectifié',
            self::Cancelled => 'Annulé',
            self::Closed => 'Clôturé',
            self::Archived => 'Archivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete, self::AwaitingInvoice, self::AwaitingDelivery => 'gray',
            self::InvoiceRegistered, self::InReception, self::ReceptionProvisional, self::ServicePending,
            self::InPreparation, self::InReconciliation, self::InCalculation, self::Resubmitted, self::Submitted,
            self::TechnicalControl, self::AdminControl, self::FinancialControl, self::AwaitingVisa => 'orange',
            self::ReceptionReserves, self::VisaReserved, self::Returned, self::AwaitingCompletion,
            self::Suspended, self::InApproval => 'yellow',
            self::ReceptionFinal, self::ServiceDone, self::ServiceCertified, self::VisaGranted,
            self::Validated, self::Accounted, self::Transmitted, self::PartiallyOrdered, self::FullyOrdered => 'green',
            self::DeliveryRejected, self::VisaRefused, self::Rejected, self::Cancelled => 'red',
            self::Rectified, self::Closed, self::Archived => 'slate',
        };
    }
}
