<?php

namespace App\Enums;

/**
 * Vocabulaire canonique des statuts du Paiement (labels & couleurs), harmonisé sur la description
 * cible (≈ 41 statuts). La colonne `status` reste stockée/comparée comme chaîne (le composant partagé
 * x-badge-statut et les comparaisons littérales en dépendent) ; cette énumération fournit la source de
 * vérité des libellés/couleurs. Les valeurs existantes (pending, executed, reconciled, rejected,
 * cancelled) sont conservées pour préserver la chaîne.
 */
enum PaymentStatus: string
{
    case Draft = 'draft';
    case Incomplete = 'incomplete';
    case InPreparation = 'in_preparation';
    case AwaitingDocuments = 'awaiting_documents';
    case BeneficiaryControl = 'beneficiary_control';
    case FraudControl = 'fraud_control';
    case AwaitingTreasury = 'awaiting_treasury';
    case Scheduled = 'scheduled';
    case InBatchConstitution = 'in_batch_constitution';
    case BatchConstituted = 'batch_constituted';
    case OrderInPreparation = 'order_in_preparation';
    case AccountingControl = 'accounting_control';
    case AwaitingCompletion = 'awaiting_completion';
    case Returned = 'returned';
    case Resubmitted = 'resubmitted';
    case Submitted = 'submitted';
    case InValidation = 'in_validation';
    case Validated = 'validated';
    case InSignature = 'in_signature';
    case Signed = 'signed';
    case ReadyToTransmit = 'ready_to_transmit';
    case Transmitted = 'transmitted';        // transmis à la banque
    case ReceivedByBank = 'received_by_bank';
    case InBankProcessing = 'in_bank_processing';
    case Executed = 'executed';
    case PartiallyExecuted = 'partially_executed';
    case RejectedByBank = 'rejected_by_bank';
    case ToRegularize = 'to_regularize';
    case Regularized = 'regularized';
    case InAccounting = 'in_accounting';
    case Accounted = 'accounted';
    case InReconciliation = 'in_reconciliation';
    case Reconciled = 'reconciled';
    case PartiallyPaid = 'partially_paid';
    case FullyPaid = 'fully_paid';
    case Paid = 'paid';
    case Pending = 'pending';                 // legacy (brouillon initial)
    case Suspended = 'suspended';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Closed = 'closed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Incomplete => 'Incomplet',
            self::InPreparation => 'En préparation',
            self::AwaitingDocuments => 'En attente de pièces',
            self::BeneficiaryControl => 'En contrôle du bénéficiaire',
            self::FraudControl => 'En contrôle anti-fraude',
            self::AwaitingTreasury => 'En attente de trésorerie',
            self::Scheduled => 'Programmé',
            self::InBatchConstitution => 'En constitution de lot',
            self::BatchConstituted => 'Lot constitué',
            self::OrderInPreparation => 'Ordre en préparation',
            self::AccountingControl => 'En contrôle comptable',
            self::AwaitingCompletion => 'En attente de complément',
            self::Returned => 'Retourné pour correction',
            self::Resubmitted => 'Resoumis',
            self::Submitted => 'Soumis',
            self::InValidation => 'En validation',
            self::Validated => 'Validé',
            self::InSignature => 'En signature',
            self::Signed => 'Signé',
            self::ReadyToTransmit => 'Prêt à transmettre',
            self::Transmitted => 'Transmis à la banque',
            self::ReceivedByBank => 'Reçu par la banque',
            self::InBankProcessing => 'En traitement bancaire',
            self::Executed => 'Exécuté',
            self::PartiallyExecuted => 'Partiellement exécuté',
            self::RejectedByBank => 'Rejeté par la banque',
            self::ToRegularize => 'À régulariser',
            self::Regularized => 'Régularisé',
            self::InAccounting => 'En comptabilisation',
            self::Accounted => 'Comptabilisé',
            self::InReconciliation => 'En rapprochement',
            self::Reconciled => 'Rapproché',
            self::PartiallyPaid => 'Partiellement payé',
            self::FullyPaid => 'Totalement payé',
            self::Paid => 'Payé',
            self::Pending => 'En attente',
            self::Suspended => 'Suspendu',
            self::Rejected => 'Rejeté',
            self::Cancelled => 'Annulé',
            self::Closed => 'Clôturé',
            self::Archived => 'Archivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete, self::InPreparation, self::AwaitingDocuments, self::Pending => 'gray',
            self::BeneficiaryControl, self::FraudControl, self::AccountingControl, self::InValidation,
            self::InSignature, self::OrderInPreparation, self::InBatchConstitution, self::BatchConstituted,
            self::Submitted, self::Resubmitted, self::ReadyToTransmit, self::ReceivedByBank,
            self::InBankProcessing, self::InAccounting, self::InReconciliation => 'orange',
            self::AwaitingTreasury, self::AwaitingCompletion, self::Returned, self::Scheduled,
            self::Suspended, self::ToRegularize, self::PartiallyExecuted => 'yellow',
            self::Validated, self::Signed, self::Transmitted, self::Executed, self::Regularized,
            self::Accounted, self::Reconciled, self::PartiallyPaid, self::FullyPaid, self::Paid => 'green',
            self::RejectedByBank, self::Rejected, self::Cancelled => 'red',
            self::Closed, self::Archived => 'slate',
        };
    }
}
