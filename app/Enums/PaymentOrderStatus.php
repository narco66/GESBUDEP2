<?php

namespace App\Enums;

/**
 * Vocabulaire canonique des statuts de l'ordonnancement (labels & couleurs), harmonisé sur la
 * description cible (≈ 37 statuts). La colonne `status` reste stockée/comparée comme chaîne (le
 * composant partagé x-badge-statut et les comparaisons littérales en dépendent) ; cette énumération
 * fournit la source de vérité des libellés/couleurs. Les valeurs existantes (draft, in_control,
 * issued, transmitted, rejected, paid, executed, cancelled) sont conservées pour préserver la chaîne.
 */
enum PaymentOrderStatus: string
{
    case Draft = 'draft';
    case Incomplete = 'incomplete';
    case InPreparation = 'in_preparation';
    case AdmissibilityControl = 'admissibility_control';
    case AwaitingDocuments = 'awaiting_documents';
    case AdminControl = 'in_control';
    case FinancialControl = 'financial_control';
    case LegalControl = 'legal_control';
    case AwaitingCompletion = 'awaiting_completion';
    case Returned = 'returned';
    case Resubmitted = 'resubmitted';
    case Submitted = 'submitted';
    case AwaitingVisa = 'awaiting_visa';
    case VisaGranted = 'visa_granted';
    case VisaReserved = 'visa_reserved';
    case VisaRefused = 'visa_refused';
    case InApproval = 'in_approval';
    case Approved = 'approved';
    case InSignature = 'in_signature';
    case Signed = 'signed';
    case Accounted = 'accounted';
    case ReadyToTransmit = 'ready_to_transmit';
    case Issued = 'issued';
    case Transmitted = 'transmitted';
    case Received = 'received';
    case AccountingControl = 'accounting_control';
    case TakenCharge = 'taken_charge';
    case ReturnedByAccountant = 'returned_by_accountant';
    case RejectedByAccountant = 'rejected_by_accountant';
    case PartiallyPaid = 'partially_paid';
    case FullyPaid = 'fully_paid';
    case Paid = 'paid';
    case Executed = 'executed';
    case Suspended = 'suspended';
    case Rejected = 'rejected';
    case Rectified = 'rectified';
    case Reissued = 'reissued';
    case Cancelled = 'cancelled';
    case Closed = 'closed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Incomplete => 'Incomplet',
            self::InPreparation => 'En préparation',
            self::AdmissibilityControl => 'En contrôle de recevabilité',
            self::AwaitingDocuments => 'En attente de pièces',
            self::AdminControl => 'En contrôle administratif',
            self::FinancialControl => 'En contrôle financier',
            self::LegalControl => 'En contrôle juridique',
            self::AwaitingCompletion => 'En attente de complément',
            self::Returned => 'Retourné pour correction',
            self::Resubmitted => 'Resoumis',
            self::Submitted => 'Soumis',
            self::AwaitingVisa => 'En attente de visa',
            self::VisaGranted => 'Visa accordé',
            self::VisaReserved => 'Visa sous réserve',
            self::VisaRefused => 'Visa refusé',
            self::InApproval => 'En approbation',
            self::Approved => 'Approuvé',
            self::InSignature => 'Mandat en signature',
            self::Signed => 'Mandat signé',
            self::Accounted => 'Ordonnancement comptabilisé',
            self::ReadyToTransmit => 'Prêt à transmettre',
            self::Issued => 'Émis',
            self::Transmitted => 'Transmis au comptable',
            self::Received => 'Reçu par le comptable',
            self::AccountingControl => 'En contrôle comptable',
            self::TakenCharge => 'Pris en charge',
            self::ReturnedByAccountant => 'Retourné par le comptable',
            self::RejectedByAccountant => 'Rejeté par le comptable',
            self::PartiallyPaid => 'Partiellement payé',
            self::FullyPaid => 'Totalement payé',
            self::Paid => 'Payé',
            self::Executed => 'Exécuté',
            self::Suspended => 'Suspendu',
            self::Rejected => 'Rejeté',
            self::Rectified => 'Rectifié',
            self::Reissued => 'Réémis',
            self::Cancelled => 'Annulé',
            self::Closed => 'Clôturé',
            self::Archived => 'Archivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete, self::InPreparation, self::AwaitingDocuments => 'gray',
            self::AdmissibilityControl, self::AdminControl, self::FinancialControl, self::LegalControl,
            self::Submitted, self::Resubmitted, self::AwaitingVisa, self::InApproval, self::InSignature,
            self::ReadyToTransmit, self::Received, self::AccountingControl => 'orange',
            self::VisaReserved, self::Returned, self::AwaitingCompletion, self::Suspended => 'yellow',
            self::VisaGranted, self::Approved, self::Signed, self::Accounted, self::Issued,
            self::Transmitted, self::TakenCharge, self::PartiallyPaid, self::FullyPaid,
            self::Paid, self::Executed => 'green',
            self::VisaRefused, self::Rejected, self::RejectedByAccountant, self::ReturnedByAccountant,
            self::Cancelled => 'red',
            self::Rectified, self::Reissued, self::Closed, self::Archived => 'slate',
        };
    }
}
