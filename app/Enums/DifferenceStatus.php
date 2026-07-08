<?php

namespace App\Enums;

/**
 * Cycle de vie d'un écart de rapprochement (§23) : détecté → à analyser → affecté → en correction →
 * en attente de pièce → justifié / régularisé / rejeté → clôturé. Stocké comme chaîne.
 */
enum DifferenceStatus: string
{
    case Detected = 'detected';
    case Analyzing = 'analyzing';
    case Assigned = 'assigned';
    case Correcting = 'correcting';
    case Awaiting = 'awaiting';
    case Justified = 'justified';
    case Regularized = 'regularized';
    case Rejected = 'rejected';
    case Closed = 'closed';

    /** Écarts non résolus (à traiter). */
    public const OPEN = ['detected', 'analyzing', 'assigned', 'correcting', 'awaiting'];

    public function label(): string
    {
        return match ($this) {
            self::Detected => 'Détecté',
            self::Analyzing => 'À analyser',
            self::Assigned => 'Affecté',
            self::Correcting => 'En correction',
            self::Awaiting => 'En attente de pièce',
            self::Justified => 'Justifié',
            self::Regularized => 'Régularisé',
            self::Rejected => 'Rejeté',
            self::Closed => 'Clôturé',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->value, self::OPEN, true);
    }
}
