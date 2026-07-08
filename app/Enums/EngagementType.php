<?php

namespace App\Enums;

/**
 * Types d'engagement (instrument juridique matérialisant la dépense) et PIÈCES JUSTIFICATIVES
 * CONDITIONNELLES associées (Lot 6). Chaque type impose un jeu de pièces obligatoires — référencées
 * par leur code DocumentType — dont la présence est contrôlée avant le visa. La liste est pilotée
 * par la configuration (pas de table dédiée) et reste alignée sur les DocumentType seedés.
 */
enum EngagementType: string
{
    case BonCommande = 'bon_commande';
    case LettreCommande = 'lettre_commande';
    case Contrat = 'contrat';
    case Marche = 'marche';
    case Convention = 'convention';
    case Decision = 'decision';

    public function label(): string
    {
        return match ($this) {
            self::BonCommande => 'Bon de commande',
            self::LettreCommande => 'Lettre de commande',
            self::Contrat => 'Contrat',
            self::Marche => 'Marché public',
            self::Convention => 'Convention / Protocole',
            self::Decision => 'Décision / Acte administratif',
        };
    }

    /**
     * Codes DocumentType des pièces justificatives OBLIGATOIRES pour ce type d'engagement.
     *
     * @return array<int, string>
     */
    public function requiredDocumentCodes(): array
    {
        return match ($this) {
            self::BonCommande => ['DEVIS', 'BC'],
            self::LettreCommande => ['DEVIS'],
            self::Contrat => ['CONTRAT'],
            self::Marche => ['CONTRAT', 'RAPPORT_ANALYSE', 'PV_ATTRIBUTION'],
            self::Convention => ['CONVENTION'],
            self::Decision => ['DECISION'],
        };
    }

    /** @return array<string, string> value => label, pour les sélecteurs. */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
