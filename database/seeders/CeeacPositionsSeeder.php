<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\PositionType;
use Illuminate\Database\Seeder;

/**
 * Postes institutionnels CEEAC — Lot 2. Ajoute un poste par rôle institutionnel, rattaché à un type de
 * poste et portant le rôle applicatif par défaut (`default_role_code`) + le type d'unité de rattachement.
 * S'exécute après PositionSeeder (postes fonctionnels) et PositionTypeSeeder. Idempotent, non destructif.
 */
class CeeacPositionsSeeder extends Seeder
{
    public function run(): void
    {
        $types = PositionType::query()->pluck('id', 'code');

        // [code, label, category, level, org_unit_type, default_role_code, position_type_code]
        $positions = [
            ['PST-EXPERT', 'Expert', 'operational', 1, 'service', 'expert', 'EXPERT'],
            ['PST-CHEF-SERVICE', 'Chef de Service', 'operational', 2, 'service', 'chef-de-service', 'CHEF_SERVICE'],
            ['PST-DIRECTEUR', 'Directeur', 'operational', 3, 'direction', 'directeur', 'DIRECTEUR'],
            ['PST-COMMISSAIRE', 'Commissaire', 'operational', 4, 'departement', 'commissaire', 'COMMISSAIRE'],
            ['PST-SG', 'Secrétaire Général', 'executive', 4, 'departement', 'secretaire-general', 'SECRETAIRE_GENERAL'],
            ['PST-VP', 'Vice-Président', 'executive', 5, 'departement', 'vice-president', 'VICE_PRESIDENT'],
            ['PST-PRESIDENT', 'Président', 'executive', 6, 'departement', 'president', 'PRESIDENT'],
            ['PST-EXPERT-BUDGET', 'Expert Budget', 'budget', 1, 'service', 'expert-budget', 'EXPERT'],
            ['PST-CS-BUDGET', 'Chef de Service Budget', 'budget', 2, 'service', 'chef-service-budget', 'CHEF_SERVICE'],
            ['PST-DIR-BUDGET', 'Directeur Budget', 'budget', 3, 'direction', 'directeur-budget', 'DIRECTEUR'],
            ['PST-EXPERT-CF', 'Expert Contrôle Financier', 'financial_control', 1, 'service', 'expert-controle-financier', 'EXPERT'],
            ['PST-CS-CF', 'Chef de Service Contrôle Financier', 'financial_control', 2, 'service', 'chef-service-controle-financier', 'CHEF_SERVICE'],
            ['PST-CF', 'Contrôleur Financier', 'financial_control', 3, 'direction', 'controleur-financier', 'CONTROLEUR_FINANCIER'],
            ['PST-COMPTABLE', 'Comptable', 'accounting', 1, 'service', 'comptable-ceeac', 'COMPTABLE'],
            ['PST-CS-COMPTA', 'Chef de Service Comptabilité', 'accounting', 2, 'service', 'chef-service-comptabilite', 'CHEF_SERVICE'],
            ['PST-AGENT-COMPTABLE', 'Agent Comptable', 'accounting', 3, 'structure_rattachee', 'agent-comptable', 'AGENT_COMPTABLE'],
            ['PST-AUDITEUR-INTERNE', 'Auditeur Interne', 'audit', 3, 'structure_rattachee', 'auditeur-interne', 'AUDITEUR_INTERNE'],
            ['PST-CHEF-STRUCTURE', 'Chef de Structure', 'operational', 3, 'structure_rattachee', 'chef-de-structure', 'CHEF_STRUCTURE'],
            ['PST-CONSEILLER', 'Conseiller', 'executive', 2, 'service', 'conseiller', 'CONSEILLER'],
            ['PST-DIR-CABINET', 'Directeur de Cabinet', 'executive', 3, 'direction', 'directeur-cabinet', 'DIRECTEUR_CABINET'],
            ['PST-CHARGE-ETUDES', 'Chargé d\'Études', 'operational', 2, 'service', 'charge-etudes', 'CHARGE_ETUDES'],
        ];

        foreach ($positions as [$code, $label, $category, $level, $orgType, $roleCode, $typeCode]) {
            Position::query()->updateOrCreate(['code' => $code], [
                'label' => $label,
                'category' => $category,
                'position_type_id' => $types[$typeCode] ?? null,
                'level' => $level,
                'org_unit_type' => $orgType,
                'default_role_code' => $roleCode,
                'is_active' => true,
            ]);
        }
    }
}
