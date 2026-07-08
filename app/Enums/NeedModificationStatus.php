<?php

namespace App\Enums;

/**
 * Cycle de vie d'un événement de modification (`need_modifications`) : demandé → autorisé/refusé →
 * appliqué → clôturé. Chaîne.
 */
enum NeedModificationStatus: string
{
    case Requested = 'requested';
    case Authorized = 'authorized';
    case Refused = 'refused';
    case Applied = 'applied';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Demandée',
            self::Authorized => 'Autorisée',
            self::Refused => 'Refusée',
            self::Applied => 'Appliquée',
            self::Closed => 'Clôturée',
        };
    }
}
