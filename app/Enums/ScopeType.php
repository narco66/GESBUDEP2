<?php

namespace App\Enums;

/**
 * Types de PÉRIMÈTRE d'autorisation (Lot 3, §26 du prompt habilitations). Un rôle ou une affectation peut
 * porter des restrictions de périmètre au-delà de l'organisationnel (budgétaire, programmatique,
 * géographique, documentaire…). Stocké comme chaîne sur role_scopes/assignment_scopes.
 */
enum ScopeType: string
{
    case Organizational = 'organizational';
    case CostCenter = 'cost_center';
    case FundingSource = 'funding_source';
    case BudgetLine = 'budget_line';
    case Exercise = 'exercise';
    case Project = 'project';
    case Program = 'program';
    case ActivityPap = 'activity_pap';
    case DocumentConfidentiality = 'document_confidentiality';
    case Geographic = 'geographic';

    public function label(): string
    {
        return match ($this) {
            self::Organizational => 'Organisationnel',
            self::CostCenter => 'Centre de coût',
            self::FundingSource => 'Source de financement',
            self::BudgetLine => 'Ligne budgétaire',
            self::Exercise => 'Exercice',
            self::Project => 'Projet',
            self::Program => 'Programme',
            self::ActivityPap => 'Activité PAP',
            self::DocumentConfidentiality => 'Confidentialité documentaire',
            self::Geographic => 'Géographique',
        };
    }
}
