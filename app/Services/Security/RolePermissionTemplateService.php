<?php

namespace App\Services\Security;

use App\Models\RoleProfile;
use Illuminate\Support\Str;

/**
 * Source unique de vérité des MODÈLES PRÉDÉFINIS de permissions par rôle CEEAC (§7, §28-29). Fournit :
 *  - les permissions RECOMMANDÉES par rôle (bundles bâtis par héritage de grade, séparation des fonctions
 *    garantie par construction) — également consommées par le CeeacRolesSeeder ;
 *  - les métadonnées de chaque permission (module, libellé lisible, caractère sensible) pour l'interface ;
 *  - les permissions INCOMPATIBLES avec la filière d'un rôle (moindre privilège / séparation des fonctions),
 *    utilisées pour avertir lors d'un ajustement manuel.
 *
 * Principe : les modèles automatiques ne mélangent JAMAIS des fonctions incompatibles (un contrôleur
 * financier n'exécute pas les paiements, un comptable n'ordonnance pas, etc.).
 */
class RolePermissionTemplateService
{
    /** Modules fonctionnels (préfixe de permission → libellé de module affiché). */
    private const MODULES = [
        'needs' => 'Expression de besoins',
        'commitments' => 'Engagement',
        'liquidations' => 'Liquidation',
        'payment_orders' => 'Ordonnancement',
        'payments' => 'Paiement',
        'budget' => 'Budget',
        'pap' => 'PAP',
        'rbm' => 'PAP',
        'indicators' => 'PAP',
        'tiers' => 'Tiers',
        'partners' => 'Tiers',
        'reconciliation' => 'Rapprochement',
        'reports' => 'Reporting',
        'documents' => 'GED',
        'audit' => 'Audit',
        'monitoring' => 'Suivi & contrôle',
        'anomaly' => 'Suivi & contrôle',
        'alert' => 'Suivi & contrôle',
        'dashboard' => 'Tableaux de bord',
        'institutional' => 'Institutionnel',
    ];

    /** Segments d'action → verbe lisible. */
    private const ACTIONS = [
        'view' => 'Consulter', 'view-all' => 'Consulter (tous périmètres)', 'create' => 'Créer',
        'update' => 'Modifier', 'validate' => 'Valider', 'print' => 'Imprimer', 'export' => 'Exporter',
        'manage' => 'Gérer', 'reserve' => 'Réserver les crédits', 'legal' => 'Contrôle de régularité',
        'account' => 'Comptabiliser', 'reconcile' => 'Rapprocher', 'take_charge' => 'Prendre en charge',
        'certify-service' => 'Certifier le service fait', 'receive' => 'Réceptionner',
        'register-invoice' => 'Enregistrer la facture', 'rectify' => 'Rectifier', 'sign' => 'Signer',
        'approve' => 'Approuver', 'grant' => 'Octroyer', 'resubmit' => 'Resoumettre',
        'return-for-correction' => 'Retourner pour correction', 'reduce' => 'Réduire', 'cancel' => 'Annuler',
        'reopen' => 'Rouvrir', 'restore' => 'Restaurer', 'block' => 'Bloquer', 'suspend' => 'Suspendre',
        'qualify' => 'Qualifier', 'merge' => 'Fusionner', 'archive' => 'Archiver', 'download' => 'Télécharger',
        'generate' => 'Générer', 'schedule' => 'Planifier', 'sync' => 'Synchroniser', 'assign' => 'Affecter',
        'resolve' => 'Résoudre', 'configure' => 'Configurer', 'upload' => 'Téléverser',
    ];

    /**
     * Familles de permissions SENSIBLES (impact fort : validation, signature, exécution, administration).
     * Reconnues par le dernier segment de l'action ou par un nom explicite.
     */
    private const SENSITIVE_ACTIONS = [
        'validate', 'sign', 'approve', 'reconcile', 'take_charge', 'grant', 'manage', 'legal', 'account',
        'merge', 'block', 'reduce', 'cancel', 'reopen', 'authorize-revision',
    ];

    private const SENSITIVE_NAMES = [
        'payments.create', 'payment_orders.create', 'commitments.reserve', 'commitments.validate',
        'institutional.approve', 'institutional.sign', 'roles.manage', 'users.manage',
    ];

    /**
     * Permissions INCOMPATIBLES avec une filière (séparation des fonctions). Empêche l'attribution de
     * fonctions que la filière ne doit jamais exercer.
     *
     * @var array<string, array<int, string>>
     */
    private const FORBIDDEN_BY_CATEGORY = [
        // Le contrôle financier vise ; il n'initie pas, n'exécute pas, ne modifie pas l'opération contrôlée.
        'financial_control' => [
            'needs.create', 'needs.update', 'needs.update-budget', 'needs.resubmit', 'needs.create-supplement',
            'commitments.create', 'commitments.reserve', 'liquidations.create', 'liquidations.certify-service',
            'liquidations.register-invoice', 'payments.create', 'payments.validate', 'payments.reconcile',
            'payment_orders.create', 'payment_orders.take_charge', 'reconciliation.create', 'reconciliation.validate',
            'budget.manage',
        ],
        // Le comptable paie ; il n'ordonnance pas, n'engage pas, n'initie pas, ne vise pas.
        'accounting' => [
            'needs.create', 'needs.update', 'needs.validate', 'commitments.create', 'commitments.reserve',
            'commitments.validate', 'commitments.legal', 'commitments.account', 'liquidations.certify-service',
            'liquidations.validate', 'payment_orders.create', 'payment_orders.validate',
        ],
        // Le budget prépare l'engagement ; il ne vise pas (contrôle financier) et n'exécute pas les paiements.
        'budget' => [
            'commitments.legal', 'commitments.account', 'commitments.validate', 'liquidations.validate',
            'payments.create', 'payments.validate', 'payments.reconcile', 'payment_orders.take_charge',
            'reconciliation.validate',
        ],
        // L'initiateur opérationnel n'exerce ni le visa, ni le contrôle budgétaire, ni l'exécution comptable.
        'operational' => [
            'commitments.legal', 'commitments.account', 'liquidations.validate', 'payments.create',
            'payments.validate', 'payments.reconcile', 'payment_orders.take_charge', 'reconciliation.validate',
            'budget.manage',
        ],
        // Les autorités exécutives approuvent/signent ; elles ne contournent pas les contrôles budgétaires,
        // financiers ou comptables et n'exécutent pas elles-mêmes les paiements.
        'executive' => [
            'payments.create', 'payments.validate', 'payments.reconcile', 'payment_orders.take_charge',
            'commitments.legal', 'commitments.account', 'reconciliation.create', 'reconciliation.validate',
        ],
    ];

    /** @var array<string, array<int, string>>|null memo rôle CEEAC → permissions recommandées */
    private ?array $recommendedMap = null;

    /**
     * Permissions recommandées pour un rôle (modèle prédéfini), ou null si le rôle n'a pas de modèle.
     *
     * @return array<int, string>|null
     */
    public function recommendedFor(string $roleName): ?array
    {
        return $this->recommendedMap()[$roleName] ?? null;
    }

    public function hasTemplate(string $roleName): bool
    {
        return isset($this->recommendedMap()[$roleName]);
    }

    /** @return array<int, string> Rôles disposant d'un modèle prédéfini. */
    public function templatedRoles(): array
    {
        return array_keys($this->recommendedMap());
    }

    /** Module d'appartenance d'une permission (à partir de son préfixe). */
    public function moduleOf(string $permission): string
    {
        $prefix = Str::before($permission, '.');

        return self::MODULES[$prefix] ?? 'Administration & référentiels';
    }

    /** Libellé lisible (description) d'une permission. */
    public function describe(string $permission): string
    {
        $segments = explode('.', $permission);
        $action = end($segments);
        $verb = self::ACTIONS[$action] ?? Str::of($action)->replace('-', ' ')->headline()->toString();

        return $verb.' — '.$this->moduleOf($permission);
    }

    /** La permission relève-t-elle d'une fonction sensible ? */
    public function isSensitive(string $permission): bool
    {
        if (in_array($permission, self::SENSITIVE_NAMES, true)) {
            return true;
        }
        $segments = explode('.', $permission);

        return in_array(end($segments), self::SENSITIVE_ACTIONS, true);
    }

    /**
     * Permissions incompatibles avec la filière du rôle (parmi une liste de permissions candidates).
     *
     * @param  array<int, string>  $among
     * @return array<int, string>
     */
    public function forbiddenFor(string $roleName, array $among): array
    {
        $category = $this->categoryOf($roleName);
        if ($category === null) {
            return [];
        }

        $forbidden = self::FORBIDDEN_BY_CATEGORY[$category] ?? [];

        return array_values(array_intersect($among, $forbidden));
    }

    /** Filière d'un rôle CEEAC (via role_profiles). */
    public function categoryOf(string $roleName): ?string
    {
        return RoleProfile::query()
            ->whereHas('role', fn ($q) => $q->where('name', $roleName))
            ->value('category');
    }

    /**
     * Définition des 16 rôles CEEAC (source unique consommée par CeeacRolesSeeder et l'interface). Bundles
     * bâtis par héritage de grade au sein de chaque filière ; séparation des fonctions garantie.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ceeacDefinitions(): array
    {
        // --- Filière opérationnelle -----------------------------------------
        $expert = ['dashboard.view', 'needs.view', 'needs.create', 'needs.update', 'needs.delete-draft',
            'needs.correct-returned',
            'needs.resubmit', 'needs.request-revision', 'needs.request-cancellation', 'needs.create-supplement',
            'needs.compare-versions', 'liquidations.view', 'liquidations.create', 'liquidations.receive',
            'liquidations.register-invoice', 'documents.view', 'documents.upload', 'reports.view',
            'assignments.view-own'];
        $chefService = $this->merge($expert, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement', 'needs.update-others-draft', 'liquidations.certify-service', 'liquidations.print', 'assignments.view-service']);
        $directeur = $this->merge($chefService, ['commitments.view', 'needs.audit.view', 'monitoring.view', 'assignments.view-direction']);
        $commissaire = $this->merge($directeur, ['commitments.validate', 'institutional.approve', 'dashboard.executive.view']);
        $secretaireGeneral = $this->merge($directeur, ['commitments.validate', 'institutional.approve', 'dashboard.executive.view', 'reports.export']);

        // --- Filière exécutive ----------------------------------------------
        $vicePresident = ['dashboard.view', 'dashboard.executive.view', 'reports.view', 'reports.export', 'institutional.approve', 'institutional.sign', 'monitoring.view', 'monitoring.view-all'];
        $president = $this->merge($vicePresident, ['delegations.grant', 'delegations.manage', 'audit.view']);

        // --- Filière Budget (DSG-DPPB-SB) -----------------------------------
        $expertBudget = ['dashboard.view', 'budget.view', 'needs.view', 'commitments.view', 'commitments.create', 'commitments.reserve', 'needs.update-budget', 'pap.view', 'monitoring.view', 'monitoring.budget', 'reports.view', 'documents.view'];
        $chefServiceBudget = $this->merge($expertBudget, ['needs.update-budget', 'reports.view']);
        $directeurBudget = $this->merge($chefServiceBudget, ['budget.manage', 'monitoring.view-all']);

        // --- Filière Contrôle financier (DPRES-CFC) -------------------------
        $expertCf = ['dashboard.view', 'needs.view', 'needs.create', 'needs.update', 'commitments.view', 'liquidations.view', 'reports.view', 'documents.view', 'monitoring.view'];
        $chefServiceCf = $this->merge($expertCf, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement', 'monitoring.budget']);
        $controleurFinancier = $this->merge($chefServiceCf, ['commitments.legal', 'commitments.account', 'commitments.validate', 'liquidations.validate']);

        // --- Filière Comptabilité (DPRES-ACC) -------------------------------
        $comptable = ['dashboard.view', 'payment_orders.view', 'payments.view', 'payments.create', 'reconciliation.view', 'reconciliation.create', 'tiers.view', 'documents.view', 'reports.view', 'needs.view', 'needs.create', 'needs.update'];
        $chefServiceComptabilite = $this->merge($comptable, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement', 'payments.validate', 'reconciliation.validate']);
        $agentComptable = $this->merge($chefServiceComptabilite, ['payment_orders.take_charge', 'payments.reconcile', 'reconciliation.reopen', 'tiers.view-all', 'tiers.bank-account.validate']);

        // --- Filière Audit interne (DPRES-AI) ------------------------------
        $expertAudit = ['dashboard.view', 'needs.view', 'needs.create', 'needs.update', 'audit.view', 'reports.view', 'reports.audit', 'documents.view', 'monitoring.view', 'monitoring.audit.view'];
        $chefServiceAudit = $this->merge($expertAudit, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement']);
        $auditeurInterne = $this->merge($chefServiceAudit, ['needs.audit.view']);

        // --- Bureaux de Liaison / Représentations ----------------------------
        $chefStructure = $this->merge($chefService, ['institutional.approve']);

        // --- Présidence / Vice-Présidence ------------------------------------
        $conseiller = $this->merge($expert, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement']);
        $chargeEtudes = $this->merge($expert, ['needs.validate', 'needs.return-for-correction', 'needs.request-complement']);
        $directeurCabinet = $this->merge($chefService, ['institutional.approve', 'needs.audit.view']);

        return [
            ['role' => 'expert', 'code' => 'expert', 'category' => 'operational', 'grade' => 1, 'permissions' => $expert, 'mapped_from' => ['initiateur'], 'description' => 'Initiateur opérationnel : expression de besoins, préparation des dossiers.'],
            ['role' => 'chef-de-service', 'code' => 'chef-de-service', 'category' => 'operational', 'grade' => 2, 'org_unit_type' => 'service', 'permissions' => $chefService, 'description' => 'Validation au niveau du service, certification du service fait.'],
            ['role' => 'directeur', 'code' => 'directeur', 'category' => 'operational', 'grade' => 3, 'org_unit_type' => 'direction', 'permissions' => $directeur, 'description' => 'Validation au niveau de la direction.'],
            ['role' => 'commissaire', 'code' => 'commissaire', 'category' => 'operational', 'grade' => 4, 'org_unit_type' => 'departement', 'permissions' => $commissaire, 'description' => 'Approbation sectorielle du département technique.'],
            ['role' => 'secretaire-general', 'code' => 'secretaire-general', 'category' => 'executive', 'grade' => 4, 'org_unit_type' => 'departement', 'default_org' => 'DSG', 'permissions' => $secretaireGeneral, 'mapped_from' => ['decideur'], 'description' => 'Coordination des directions d\'appui du Secrétariat Général.'],
            ['role' => 'vice-president', 'code' => 'vice-president', 'category' => 'executive', 'grade' => 5, 'default_org' => 'DVPRES', 'permissions' => $vicePresident, 'description' => 'Autorité exécutive déléguée.'],
            ['role' => 'president', 'code' => 'president', 'category' => 'executive', 'grade' => 6, 'default_org' => 'DPRES', 'permissions' => $president, 'description' => 'Autorité supérieure (non super-administrateur technique).'],

            ['role' => 'expert-budget', 'code' => 'expert-budget', 'category' => 'budget', 'grade' => 1, 'org_unit_type' => 'service', 'default_org' => 'DSG-DPPB-SB', 'permissions' => $expertBudget, 'mapped_from' => ['gestionnaire_credits'], 'description' => 'Contrôle d\'imputation et de disponibilité, préparation des réservations.'],
            ['role' => 'chef-service-budget', 'code' => 'chef-service-budget', 'category' => 'budget', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DSG-DPPB-SB', 'permissions' => $chefServiceBudget, 'description' => 'Validation des imputations et réservations du Service Budget.'],
            ['role' => 'directeur-budget', 'code' => 'directeur-budget', 'category' => 'budget', 'grade' => 3, 'org_unit_type' => 'direction', 'default_org' => 'DSG-DPPB', 'permissions' => $directeurBudget, 'description' => 'Supervision du contrôle budgétaire (Direction Planification, Programmes et Budget).'],

            ['role' => 'expert-controle-financier', 'code' => 'expert-controle-financier', 'category' => 'financial_control', 'grade' => 1, 'org_unit_type' => 'service', 'default_org' => 'DPRES-CFC-SCF', 'permissions' => $expertCf, 'description' => 'Instruction des dossiers soumis au Contrôle financier.'],
            ['role' => 'chef-service-controle-financier', 'code' => 'chef-service-controle-financier', 'category' => 'financial_control', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DPRES-CFC-SCF', 'permissions' => $chefServiceCf, 'description' => 'Supervision des instructions, proposition de visa.'],
            ['role' => 'controleur-financier', 'code' => 'controleur-financier', 'category' => 'financial_control', 'grade' => 3, 'default_org' => 'DPRES-CFC', 'permissions' => $controleurFinancier, 'mapped_from' => ['controleur_financier'], 'description' => 'Visa financier (indépendance vis-à-vis initiateur/Budget/Ordonnateur/Comptable).'],

            ['role' => 'comptable-ceeac', 'code' => 'comptable', 'category' => 'accounting', 'grade' => 1, 'org_unit_type' => 'service', 'default_org' => 'DPRES-ACC', 'permissions' => $comptable, 'mapped_from' => ['comptable'], 'description' => 'Préparation de la prise en charge, des écritures et des paiements.'],
            ['role' => 'chef-service-comptabilite', 'code' => 'chef-service-comptabilite', 'category' => 'accounting', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DPRES-ACC', 'permissions' => $chefServiceComptabilite, 'description' => 'Contrôle des écritures et paiements préparés.'],
            ['role' => 'agent-comptable', 'code' => 'agent-comptable', 'category' => 'accounting', 'grade' => 3, 'default_org' => 'DPRES-ACC', 'permissions' => $agentComptable, 'mapped_from' => ['comptable'], 'description' => 'Validation N2 des besoins ACC, prise en charge et rapprochements.'],

            ['role' => 'expert-audit-interne', 'code' => 'expert-audit-interne', 'category' => 'audit', 'grade' => 1, 'org_unit_type' => 'service', 'default_org' => 'DPRES-AI-SAI', 'permissions' => $expertAudit, 'description' => 'Saisie des besoins Audit Interne.'],
            ['role' => 'chef-service-audit-interne', 'code' => 'chef-service-audit-interne', 'category' => 'audit', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DPRES-AI-SAI', 'permissions' => $chefServiceAudit, 'description' => 'Validation N1 des besoins Audit Interne.'],
            ['role' => 'auditeur-interne', 'code' => 'auditeur-interne', 'category' => 'audit', 'grade' => 3, 'default_org' => 'DPRES-AI', 'permissions' => $auditeurInterne, 'description' => 'Validation N2 des besoins Audit Interne.'],

            ['role' => 'chef-de-structure', 'code' => 'chef-de-structure', 'category' => 'operational', 'grade' => 3, 'org_unit_type' => 'structure_rattachee', 'permissions' => $chefStructure, 'description' => 'Validation N2 des Bureaux de Liaison et Représentations.'],

            ['role' => 'conseiller', 'code' => 'conseiller', 'category' => 'executive', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DPRES-CAB-CONS', 'permissions' => $conseiller, 'description' => 'Validation N1 des besoins du Cabinet du Président (Conseillers).'],
            ['role' => 'directeur-cabinet', 'code' => 'directeur-cabinet', 'category' => 'executive', 'grade' => 3, 'org_unit_type' => 'direction', 'permissions' => $directeurCabinet, 'description' => 'Validation N2 des besoins Présidence et Vice-Présidence.'],
            ['role' => 'charge-etudes', 'code' => 'charge-etudes', 'category' => 'operational', 'grade' => 2, 'org_unit_type' => 'service', 'default_org' => 'DVPRES-CAB-CE', 'permissions' => $chargeEtudes, 'description' => 'Validation N1 des besoins du Cabinet de la Vice-Présidence.'],
        ];
    }

    /** @return array<string, array<int, string>> */
    private function recommendedMap(): array
    {
        if ($this->recommendedMap !== null) {
            return $this->recommendedMap;
        }

        $map = [];
        foreach ($this->ceeacDefinitions() as $def) {
            $map[$def['role']] = $def['permissions'];
        }

        return $this->recommendedMap = $map;
    }

    /**
     * @param  array<int, string>  $base
     * @param  array<int, string>  $extra
     * @return array<int, string>
     */
    private function merge(array $base, array $extra): array
    {
        return array_values(array_unique(array_merge($base, $extra)));
    }
}
