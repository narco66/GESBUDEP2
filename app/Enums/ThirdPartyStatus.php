<?php

namespace App\Enums;

/**
 * Vocabulaire canonique du cycle de vie / qualification d'un tiers (labels & couleurs). La colonne
 * `status` reste stockée/comparée comme chaîne (le composant partagé x-badge-statut et les
 * comparaisons littérales en dépendent). Les valeurs existantes (active, suspended, blocked,
 * archived) sont conservées pour préserver la chaîne de la dépense.
 */
enum ThirdPartyStatus: string
{
    case Draft = 'draft';
    case Incomplete = 'incomplete';
    case InVerification = 'in_verification';
    case AwaitingCompletion = 'awaiting_completion';
    case Qualified = 'qualified';
    case Validated = 'validated';
    case Active = 'active';
    case Suspended = 'suspended';
    case Blocked = 'blocked';
    case Rejected = 'rejected';
    case Archived = 'archived';

    /**
     * Statuts ÉLIGIBLES à une opération financière (application progressive : l'existant seedé en
     * « active » reste utilisable au même titre qu'un tiers « validé » ou « qualifié »).
     *
     * @var array<int, string>
     */
    public const ELIGIBLE = ['active', 'validated', 'qualified'];

    public function isEligible(): bool
    {
        return in_array($this->value, self::ELIGIBLE, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Incomplete => 'Incomplet',
            self::InVerification => 'En vérification',
            self::AwaitingCompletion => 'En attente de complément',
            self::Qualified => 'Qualifié',
            self::Validated => 'Validé',
            self::Active => 'Actif',
            self::Suspended => 'Suspendu',
            self::Blocked => 'Bloqué',
            self::Rejected => 'Rejeté',
            self::Archived => 'Archivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Incomplete, self::Archived => 'gray',
            self::InVerification, self::AwaitingCompletion => 'orange',
            self::Suspended => 'yellow',
            self::Qualified, self::Validated, self::Active => 'green',
            self::Blocked, self::Rejected => 'red',
        };
    }
}
