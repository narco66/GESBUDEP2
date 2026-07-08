<?php

namespace App\Enums;

/**
 * Catégorie fonctionnelle d'un rôle institutionnel CEEAC (§7 du prompt habilitations). Sert à regrouper
 * les 16 rôles hiérarchiques et à raisonner sur la séparation des fonctions (Budget ≠ Contrôle financier
 * ≠ Comptabilité ≠ initiateur ≠ exécutif). Stocké comme chaîne sur `role_profiles.category`.
 */
enum RoleCategory: string
{
    case Operational = 'operational';        // initiateurs & opérationnels
    case Budget = 'budget';                  // filière Budget (DSG-DPPB-SB)
    case FinancialControl = 'financial_control'; // filière Contrôle financier (DPRES-CFC)
    case Accounting = 'accounting';          // filière Comptabilité (DPRES-ACC)
    case Executive = 'executive';            // autorités exécutives
    case CrossCutting = 'cross_cutting';     // transverses/techniques

    public function label(): string
    {
        return match ($this) {
            self::Operational => 'Opérationnel',
            self::Budget => 'Budget',
            self::FinancialControl => 'Contrôle financier',
            self::Accounting => 'Comptabilité',
            self::Executive => 'Exécutif',
            self::CrossCutting => 'Transverse',
        };
    }
}
