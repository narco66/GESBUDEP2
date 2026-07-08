<?php

namespace Database\Seeders;

use App\Models\RoleIncompatibility;
use Illuminate\Database\Seeder;

/**
 * Matrice des incompatibilités de rôles CEEAC — Lot 6 (§29). Exprimée par FILIÈRES pour couvrir tous les
 * rôles des filières concernées sans énumérer chaque paire. Principes de séparation des fonctions des
 * finances publiques :
 *  - le Contrôle financier est incompatible avec toute fonction qu'il contrôle (initiation, budget,
 *    comptabilité, ordonnancement) ;
 *  - l'ordonnateur (exécutif) est incompatible avec le comptable (règle fondamentale ordonnateur/comptable) ;
 *  - la comptabilité est incompatible avec l'initiation et le budget (séparation exécution/engagement) ;
 *  - l'audit est incompatible avec toute fonction opérationnelle (indépendance).
 * Idempotent. Les filières transverses (cross_cutting) ne sont jamais en conflit.
 */
class RoleIncompatibilitySeeder extends Seeder
{
    /** @var array<int, array{0:string, 1:string, 2:string}> [filière A, filière B, motif] */
    private const CATEGORY_PAIRS = [
        ['financial_control', 'operational', 'Le contrôle financier ne peut initier les dépenses qu\'il vise'],
        ['financial_control', 'budget', 'Le contrôle financier est indépendant de la préparation budgétaire'],
        ['financial_control', 'accounting', 'Le contrôle financier ne peut assurer la comptabilité qu\'il contrôle'],
        ['financial_control', 'executive', 'Le contrôle financier vise les actes de l\'ordonnateur'],
        ['accounting', 'executive', 'Séparation fondamentale ordonnateur / comptable'],
        ['accounting', 'operational', 'Le comptable ne peut initier les dépenses qu\'il paie'],
        ['accounting', 'budget', 'Séparation exécution comptable / engagement budgétaire'],
        ['audit', 'operational', 'Indépendance de l\'audit vis-à-vis des fonctions opérationnelles'],
        ['audit', 'budget', 'Indépendance de l\'audit vis-à-vis du budget'],
        ['audit', 'financial_control', 'Indépendance de l\'audit vis-à-vis du contrôle financier'],
        ['audit', 'accounting', 'Indépendance de l\'audit vis-à-vis de la comptabilité'],
        ['audit', 'executive', 'Indépendance de l\'audit vis-à-vis de l\'ordonnancement'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORY_PAIRS as [$catA, $catB, $reason]) {
            $a = min($catA, $catB);
            $b = max($catA, $catB);

            RoleIncompatibility::query()->updateOrCreate(
                ['kind' => 'category', 'ref_a' => $a, 'ref_b' => $b, 'applies_to' => 'all'],
                ['incompatibility_type' => 'absolute', 'reason' => $reason, 'is_active' => true],
            );
        }
    }
}
