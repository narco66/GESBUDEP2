<?php

namespace Database\Seeders;

use App\Models\PositionType;
use Illuminate\Database\Seeder;

/** Catalogue des types de poste CEEAC (grade) — Lot 2. Idempotent. */
class PositionTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'PRESIDENT', 'label' => 'Président', 'category' => 'executive', 'hierarchy_level' => 6],
            ['code' => 'VICE_PRESIDENT', 'label' => 'Vice-Président', 'category' => 'executive', 'hierarchy_level' => 5],
            ['code' => 'COMMISSAIRE', 'label' => 'Commissaire', 'category' => 'operational', 'hierarchy_level' => 4],
            ['code' => 'SECRETAIRE_GENERAL', 'label' => 'Secrétaire Général', 'category' => 'executive', 'hierarchy_level' => 4],
            ['code' => 'DIRECTEUR', 'label' => 'Directeur', 'category' => 'operational', 'hierarchy_level' => 3],
            ['code' => 'CHEF_SERVICE', 'label' => 'Chef de Service', 'category' => 'operational', 'hierarchy_level' => 2],
            ['code' => 'EXPERT', 'label' => 'Expert', 'category' => 'operational', 'hierarchy_level' => 1],
            ['code' => 'CONTROLEUR_FINANCIER', 'label' => 'Contrôleur Financier', 'category' => 'financial_control', 'hierarchy_level' => 3],
            ['code' => 'AGENT_COMPTABLE', 'label' => 'Agent Comptable', 'category' => 'accounting', 'hierarchy_level' => 3],
            ['code' => 'AUDITEUR_INTERNE', 'label' => 'Auditeur Interne', 'category' => 'audit', 'hierarchy_level' => 3],
            ['code' => 'CHEF_STRUCTURE', 'label' => 'Chef de Structure', 'category' => 'operational', 'hierarchy_level' => 3],
            ['code' => 'COMPTABLE', 'label' => 'Comptable', 'category' => 'accounting', 'hierarchy_level' => 1],
            ['code' => 'CONSEILLER', 'label' => 'Conseiller', 'category' => 'executive', 'hierarchy_level' => 2],
            ['code' => 'DIRECTEUR_CABINET', 'label' => 'Directeur de Cabinet', 'category' => 'executive', 'hierarchy_level' => 3],
            ['code' => 'CHARGE_ETUDES', 'label' => 'Chargé d\'Études', 'category' => 'operational', 'hierarchy_level' => 2],
        ];

        foreach ($types as $type) {
            PositionType::query()->updateOrCreate(['code' => $type['code']], $type);
        }
    }
}
