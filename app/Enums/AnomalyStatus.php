<?php

namespace App\Enums;

/**
 * Cycle de traitement d'une anomalie (§24.3) : détectée → qualifiée → affectée → analysée → corrigée →
 * validée → clôturée, avec réouverture possible. Stocké comme chaîne. `OPEN` = statuts non clôturés.
 */
enum AnomalyStatus: string
{
    case Detected = 'detected';
    case Qualified = 'qualified';
    case Assigned = 'assigned';
    case Analyzing = 'analyzing';
    case Corrected = 'corrected';
    case Validated = 'validated';
    case Closed = 'closed';
    case Reopened = 'reopened';

    /** Statuts considérés comme « ouverts » (à traiter). */
    public const OPEN = ['detected', 'qualified', 'assigned', 'analyzing', 'corrected', 'reopened'];

    public function label(): string
    {
        return match ($this) {
            self::Detected => 'Détectée',
            self::Qualified => 'Qualifiée',
            self::Assigned => 'Affectée',
            self::Analyzing => 'En analyse',
            self::Corrected => 'Corrigée',
            self::Validated => 'Validée',
            self::Closed => 'Clôturée',
            self::Reopened => 'Réouverte',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->value, self::OPEN, true);
    }
}
