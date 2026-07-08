<?php

namespace App\Services\Expenditure;

/**
 * Paramétrage des circuits de validation N1/N2 pour les structures spécifiques CEEAC.
 */
class NeedValidationStructureRules
{
    public const POSITION_CHEF_SERVICE = 'PST-CHEF-SERVICE';

    public const POSITION_AGENT_COMPTABLE = 'PST-AGENT-COMPTABLE';

    public const POSITION_CONTROLEUR_FINANCIER = 'PST-CF';

    public const POSITION_AUDITEUR_INTERNE = 'PST-AUDITEUR-INTERNE';

    public const POSITION_CHEF_STRUCTURE = 'PST-CHEF-STRUCTURE';

    public const POSITION_CS_COMPTA = 'PST-CS-COMPTA';

    public const POSITION_CS_CF = 'PST-CS-CF';

    public const POSITION_CONSEILLER = 'PST-CONSEILLER';

    public const POSITION_DIR_CABINET = 'PST-DIR-CABINET';

    public const POSITION_CHARGE_ETUDES = 'PST-CHARGE-ETUDES';

    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            [
                'code' => 'agence_comptable',
                'label' => 'Agence Comptable Centrale',
                'root_codes' => ['DPRES-ACC'],
                'root_prefixes' => ['DPRES-ACC-'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE, self::POSITION_CS_COMPTA],
                'n2_position_codes' => [self::POSITION_AGENT_COMPTABLE],
                'n2_anchor' => 'root',
            ],
            [
                'code' => 'controle_financier_central',
                'label' => 'Contrôle Financier Central',
                'root_codes' => ['DPRES-CFC'],
                'root_prefixes' => ['DPRES-CFC-'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE, self::POSITION_CS_CF],
                'n2_position_codes' => [self::POSITION_CONTROLEUR_FINANCIER],
                'n2_anchor' => 'root',
            ],
            [
                'code' => 'audit_interne',
                'label' => 'Audit Interne',
                'root_codes' => ['DPRES-AI'],
                'root_prefixes' => ['DPRES-AI-'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE],
                'n2_position_codes' => [self::POSITION_AUDITEUR_INTERNE],
                'n2_anchor' => 'root',
            ],
            [
                'code' => 'bureau_liaison',
                'label' => 'Bureau de Liaison',
                'root_codes' => ['DPRES-BL'],
                'root_prefixes' => ['DPRES-BL-'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE],
                'n2_position_codes' => [self::POSITION_CHEF_STRUCTURE],
                'n2_anchor' => 'structure_rattachee',
                'n2_parent_root_code' => 'DPRES-BL',
            ],
            [
                'code' => 'representation',
                'label' => 'Représentation / Centre régional',
                'unit_types' => ['centre_regional'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE],
                'n2_position_codes' => [self::POSITION_CHEF_STRUCTURE],
                'n2_anchor' => 'centre_regional',
            ],
            [
                'code' => 'presidence',
                'label' => 'Présidence de la Commission',
                'root_codes' => ['DPRES-CAB'],
                'root_prefixes' => ['DPRES-CAB-'],
                'n1_position_codes' => [self::POSITION_CHEF_SERVICE, self::POSITION_CONSEILLER],
                'n2_position_codes' => [self::POSITION_DIR_CABINET],
                'n2_anchor' => 'cabinet_direction',
                'n2_parent_root_code' => 'DPRES-CAB',
            ],
            [
                'code' => 'vice_presidence',
                'label' => 'Vice-Présidence de la Commission',
                'root_codes' => ['DVPRES'],
                'root_prefixes' => ['DVPRES-CAB', 'DVPRES-CAB-'],
                'n1_position_codes' => [self::POSITION_CHARGE_ETUDES],
                'n2_position_codes' => [self::POSITION_DIR_CABINET],
                'n2_anchor' => 'cabinet_direction',
                'n2_parent_root_code' => 'DVPRES-CAB',
            ],
        ];
    }
}
