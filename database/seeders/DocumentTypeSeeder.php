<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'DEVIS', 'label' => 'Devis / Proforma', 'module' => 'M09', 'is_mandatory' => false],
            ['code' => 'BC', 'label' => 'Bon de commande', 'module' => 'M10', 'is_mandatory' => true],
            ['code' => 'CONTRAT', 'label' => 'Contrat / Marché', 'module' => 'M10', 'is_mandatory' => false],
            ['code' => 'CERTIFICAT_ENGAGEMENT', 'label' => 'Certificat d\'engagement', 'module' => 'M10', 'is_mandatory' => false],
            // Pièces justificatives conditionnelles de l'engagement (Lot 6).
            ['code' => 'RAPPORT_ANALYSE', 'label' => 'Rapport d\'analyse des offres', 'module' => 'M10', 'is_mandatory' => false],
            ['code' => 'PV_ATTRIBUTION', 'label' => 'PV d\'attribution', 'module' => 'M10', 'is_mandatory' => false],
            ['code' => 'CONVENTION', 'label' => 'Convention / Protocole', 'module' => 'M10', 'is_mandatory' => false],
            ['code' => 'DECISION', 'label' => 'Décision / Acte administratif', 'module' => 'M10', 'is_mandatory' => false],
            ['code' => 'FACTURE', 'label' => 'Facture', 'module' => 'M11', 'is_mandatory' => true],
            ['code' => 'FICHE_LIQUIDATION', 'label' => 'Fiche de liquidation', 'module' => 'M11', 'is_mandatory' => false],
            ['code' => 'PV_RECEPTION', 'label' => 'PV de réception', 'module' => 'M11', 'is_mandatory' => true],
            ['code' => 'ORDONNANCEMENT', 'label' => 'Ordre de paiement signé', 'module' => 'M12', 'is_mandatory' => false],
            ['code' => 'JUSTIFICATIF', 'label' => 'Justificatif divers', 'module' => null, 'is_mandatory' => false],
        ];

        foreach ($types as $type) {
            DocumentType::query()->updateOrCreate(['code' => $type['code']], $type);
        }
    }
}
