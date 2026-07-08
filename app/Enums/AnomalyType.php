<?php

namespace App\Enums;

/**
 * Catégories d'anomalie du module transversal de suivi (§24.1). La colonne `category` est stockée/
 * comparée comme chaîne ; l'enum fournit uniquement le vocabulaire canonique et les libellés FR.
 */
enum AnomalyType: string
{
    case Budgetary = 'budgetary';
    case Accounting = 'accounting';
    case Financial = 'financial';
    case Bank = 'bank';
    case Documentary = 'documentary';
    case Workflow = 'workflow';
    case Beneficiary = 'beneficiary';
    case Calculation = 'calculation';
    case Delay = 'delay';
    case Pap = 'pap';
    case Security = 'security';
    case Segregation = 'segregation';
    case Data = 'data';

    public function label(): string
    {
        return match ($this) {
            self::Budgetary => 'Budgétaire',
            self::Accounting => 'Comptable',
            self::Financial => 'Financière',
            self::Bank => 'Bancaire',
            self::Documentary => 'Documentaire',
            self::Workflow => 'Workflow',
            self::Beneficiary => 'Bénéficiaire',
            self::Calculation => 'Calcul',
            self::Delay => 'Délai',
            self::Pap => 'PAP',
            self::Security => 'Sécurité',
            self::Segregation => 'Séparation des fonctions',
            self::Data => 'Données',
        };
    }
}
