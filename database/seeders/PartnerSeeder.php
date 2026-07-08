<?php

namespace Database\Seeders;

use App\Models\ThirdParty;
use Illuminate\Database\Seeder;

class PartnerSeeder extends Seeder
{
    public function run(): void
    {
        $partners = [
            ['code' => 'UE', 'legal_name' => 'Union Européenne', 'type' => 'bilateral', 'country_code' => 'EU', 'country_label' => 'Union Européenne'],
            ['code' => 'BAD', 'legal_name' => 'Banque Africaine de Développement', 'type' => 'multilateral', 'country_code' => 'CI', 'country_label' => 'Côte d\'Ivoire'],
            ['code' => 'PNUD', 'legal_name' => 'Programme des Nations Unies pour le Développement', 'type' => 'onu', 'country_code' => 'INT', 'country_label' => 'International'],
            ['code' => 'AFD', 'legal_name' => 'Agence Française de Développement', 'type' => 'bilateral', 'country_code' => 'FR', 'country_label' => 'France'],
            ['code' => 'GIZ', 'legal_name' => 'Deutsche Gesellschaft für Internationale Zusammenarbeit', 'type' => 'bilateral', 'country_code' => 'DE', 'country_label' => 'Allemagne'],
            ['code' => 'BADEA', 'legal_name' => 'Banque Arabe pour le Développement Économique en Afrique', 'type' => 'multilateral', 'country_code' => 'SA', 'country_label' => 'Arabie Saoudite'],
            ['code' => 'JICA', 'legal_name' => 'Japan International Cooperation Agency', 'type' => 'bilateral', 'country_code' => 'JP', 'country_label' => 'Japon'],
        ];

        foreach ($partners as $partner) {
            ThirdParty::query()->updateOrCreate(
                ['code' => $partner['code']],
                array_merge($partner, ['status' => 'active', 'risk_level' => 'normal'])
            );
        }
    }
}
