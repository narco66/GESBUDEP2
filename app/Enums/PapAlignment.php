<?php

namespace App\Enums;

/**
 * Rattachement d'un besoin au Plan d'Actions Prioritaires, DÉRIVÉ de son imputation budgétaire
 * (une ligne budgétaire porte, ou non, un pap_item_id — source de vérité de la consolidation
 * PAP / hors-PAP du budget CEEAC).
 */
enum PapAlignment: string
{
    case Aligned = 'aligned';   // toutes les imputations sont PAP
    case OffPap = 'off_pap';    // toutes les imputations sont hors-PAP (budget par nature)
    case Mixed = 'mixed';       // imputations mixtes PAP + hors-PAP

    public function label(): string
    {
        return match ($this) {
            self::Aligned => 'PAP',
            self::OffPap => 'Hors-PAP',
            self::Mixed => 'Mixte PAP / hors-PAP',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Aligned => 'violet',
            self::OffPap => 'info',
            self::Mixed => 'amber',
        };
    }
}
