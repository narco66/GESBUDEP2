<?php

namespace App\Enums;

/**
 * NATURE du sujet auquel s'applique un plafond d'autorisation (Lot 4). Un plafond se rattache soit à un
 * rôle (toute personne le portant), soit à un poste, soit à une personne (user) nommément, soit à une
 * structure organisationnelle (et ses services subordonnés). Stocké sur `approval_limits.subject_kind`.
 */
enum LimitSubjectKind: string
{
    case Role = 'role';                        // subject_ref = nom du rôle Spatie
    case Position = 'position';                // subject_ref = code du poste
    case User = 'user';                        // subject_ref = id de la personne
    case OrganizationUnit = 'organization_unit'; // subject_ref = code de la structure

    public function label(): string
    {
        return match ($this) {
            self::Role => 'Rôle',
            self::Position => 'Poste',
            self::User => 'Personne',
            self::OrganizationUnit => 'Structure',
        };
    }
}
