<?php

namespace App\Enums;

/**
 * Nature d'une prise de fonction temporaire (Lot 5). L'INTÉRIM remplace un titulaire absent (la personne
 * assure pleinement la fonction pendant une période) ; la SUPPLÉANCE désigne un adjoint permanent habilité
 * à agir en lieu et place du titulaire (ex. suppléant d'ordonnateur). Stocké sur `acting_assignments.type`.
 */
enum ActingType: string
{
    case Interim = 'interim';
    case Suppleance = 'suppleance';

    public function label(): string
    {
        return match ($this) {
            self::Interim => 'Intérim',
            self::Suppleance => 'Suppléance',
        };
    }
}
