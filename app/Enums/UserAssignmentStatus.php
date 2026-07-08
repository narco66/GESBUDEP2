<?php

namespace App\Enums;

enum UserAssignmentStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
    case Suspended = 'suspended';
    case Expired = 'expired';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Ended => 'Clôturée',
            self::Suspended => 'Suspendue',
            self::Expired => 'Expirée',
        };
    }
}
