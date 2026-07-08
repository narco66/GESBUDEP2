<?php

namespace App\Enums;

/**
 * Niveaux de gravité d'une anomalie ou d'un écart (§24.2). Ordonnés du moins au plus grave ; `rank()`
 * permet le tri/escalade. Stocké comme chaîne.
 */
enum AnomalySeverity: string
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

    public function color(): string
    {
        return match ($this) {
            self::Information => 'info',
            self::Low => 'neutral',
            self::Medium => 'warning',
            self::High => 'amber',
            self::Critical => 'danger',
        };
    }
}
