<?php

namespace App\Enums;

/**
 * Niveaux de priorité d'une alerte (§25). Utilisé pour le classement et l'escalade. Stocké comme chaîne.
 */
enum AlertLevel: string
{
    case Information = 'information';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Information => 'Information',
            self::Low => 'Faible',
            self::Medium => 'Moyenne',
            self::High => 'Élevée',
            self::Critical => 'Critique',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Information => 0,
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }
}
