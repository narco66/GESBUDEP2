<?php

namespace App\Enums;

/**
 * Cycle de vie d'une Expression de besoins. La colonne `status` reste stockée/comparée comme CHAÎNE
 * (le composant x-badge-statut et les nombreux `in_array($need->status, [...])` en dépendent) ; l'enum
 * fournit le vocabulaire canonique + les GARDE-FOUS d'éditabilité utilisés par la couche de modification.
 */
enum NeedStatus: string
{
    case Draft = 'draft';
    case Incomplete = 'incomplete';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case Returned = 'returned';
    case AwaitingCompletion = 'awaiting_completion';
    case UnderRevision = 'under_revision';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Reserved = 'reserved';
    case Transformed = 'transformed';
    case Cancelled = 'cancelled';
    case Closed = 'closed';

    /**
     * Statuts où les champs métier sont MODIFIABLES (directement, par le demandeur) : brouillon,
     * incomplet, retourné pour correction, en attente de complément.
     */
    public const EDITABLE = ['draft', 'incomplete', 'returned', 'awaiting_completion'];

    /** Statuts modifiables via le formulaire complet (Besoins\Form) — pas la correction ciblée. */
    public const FORM_EDITABLE = ['draft', 'incomplete', 'returned'];

    /**
     * Statuts VALIDÉS/aval : la version est IMMUABLE ; toute modification passe par une révision qui
     * crée une nouvelle version (jamais d'écrasement).
     */
    public const IMMUTABLE = ['approved', 'reserved', 'transformed', 'closed'];

    /** Statuts d'annulation possible directe (avant toute validation définitive). */
    public const CANCELLABLE_DIRECTLY = ['draft', 'incomplete', 'submitted', 'in_review', 'returned', 'awaiting_completion'];

    public function isEditable(): bool
    {
        return in_array($this->value, self::EDITABLE, true);
    }

    /** Statut validé/aval : modification uniquement via révision (nouvelle version). */
    public function isImmutable(): bool
    {
        return in_array($this->value, self::IMMUTABLE, true);
    }

    public function canRevise(): bool
    {
        return $this->isImmutable();
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Incomplete => 'Incomplet',
            self::Submitted => 'Soumis',
            self::InReview => 'En validation',
            self::Returned => 'Retourné',
            self::AwaitingCompletion => 'En attente de complément',
            self::UnderRevision => 'En révision',
            self::Rejected => 'Rejeté',
            self::Approved => 'Approuvé',
            self::Reserved => 'Réservé',
            self::Transformed => 'Transformé en engagement',
            self::Cancelled => 'Annulé',
            self::Closed => 'Clôturé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete => 'gray',
            self::Submitted, self::InReview, self::UnderRevision => 'orange',
            self::Approved, self::Reserved, self::Transformed => 'green',
            self::Rejected, self::Cancelled => 'red',
            self::Returned, self::AwaitingCompletion => 'yellow',
            self::Closed => 'slate',
        };
    }
}
