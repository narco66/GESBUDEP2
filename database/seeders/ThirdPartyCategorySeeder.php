<?php

namespace Database\Seeders;

use App\Models\ThirdPartyCategory;
use Illuminate\Database\Seeder;

/**
 * Typologie des tiers (référentiel des catégories). Un même tiers peut appartenir à plusieurs
 * catégories. Idempotent (updateOrCreate par code).
 */
class ThirdPartyCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['code' => 'FOURNISSEUR', 'label' => 'Fournisseur'],
            ['code' => 'PRESTATAIRE', 'label' => 'Prestataire de services'],
            ['code' => 'CONSULTANT', 'label' => 'Consultant'],
            ['code' => 'ENTREPRENEUR', 'label' => 'Entrepreneur'],
            ['code' => 'BENEF_INDIV', 'label' => 'Bénéficiaire individuel'],
            ['code' => 'BENEF_INSTIT', 'label' => 'Bénéficiaire institutionnel'],
            ['code' => 'PTF', 'label' => 'Partenaire technique et financier'],
            ['code' => 'ORG_PUBLIC', 'label' => 'Organisme public'],
            ['code' => 'ADMIN_FISCALE', 'label' => 'Administration fiscale'],
            ['code' => 'ORG_SOCIAL', 'label' => 'Organisme social'],
            ['code' => 'BANQUE', 'label' => 'Banque / établissement financier'],
            ['code' => 'AGENT', 'label' => 'Agent / personnel'],
            ['code' => 'CREANCIER', 'label' => 'Créancier'],
            ['code' => 'SOUS_TRAITANT', 'label' => 'Sous-traitant'],
            ['code' => 'ASSOCIATION', 'label' => 'Association'],
            ['code' => 'ORG_INTERNATIONALE', 'label' => 'Organisation internationale'],
            ['code' => 'AUTRE', 'label' => 'Autre'],
        ];

        foreach ($categories as $c) {
            ThirdPartyCategory::query()->updateOrCreate(['code' => $c['code']], array_merge($c, ['is_active' => true]));
        }
    }
}
