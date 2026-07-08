<?php

namespace App\Enums;

/**
 * Statuts d'un plan d'action correctif et de ses actions (§26) : à planifier → planifiée → en cours →
 * en retard / bloquée → réalisée → vérifiée → clôturée. Partagé par le plan et ses actions. Chaîne.
 */
enum ActionPlanStatus: string
{
    case ToPlan = 'to_plan';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Late = 'late';
    case Blocked = 'blocked';
    case Done = 'done';
    case Verified = 'verified';
    case Closed = 'closed';

    /** Statuts « ouverts » (le plan/l'action n'est pas encore soldé). */
    public const OPEN = ['to_plan', 'planned', 'in_progress', 'late', 'blocked'];

    public function label(): string
    {
        return match ($this) {
            self::ToPlan => 'À planifier',
            self::Planned => 'Planifiée',
            self::InProgress => 'En cours',
            self::Late => 'En retard',
            self::Blocked => 'Bloquée',
            self::Done => 'Réalisée',
            self::Verified => 'Vérifiée',
            self::Closed => 'Clôturée',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->value, self::OPEN, true);
    }
}
