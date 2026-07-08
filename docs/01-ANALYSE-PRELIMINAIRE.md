# GESBUDEP — Analyse préliminaire

> Version 1.0 — 02/07/2026  
> Référence : Cahier des charges v1.0 (30/06/2026) + 49 maquettes UI/PDF

## 1. Synthèse exécutive

GESBUDEP est le système intégré de gestion de la chaîne de la dépense de la Commission de la CEEAC. L'application couvre le cycle complet :

**Expression de besoin → Réservation → Engagement (admin/juridique/comptable) → Liquidation → Ordonnancement → Paiement → Suivi → Reporting**

**État actuel du dépôt** : Laravel 13.8 skeleton, PostgreSQL cible, packages Livewire 4, Spatie Permission, Sanctum, DomPDF, Maatwebsite Excel installés.

## 2. Acteurs et profils (§9 CDC)

| Profil | Responsabilité |
|--------|----------------|
| Administrateur système | Infrastructure, comptes techniques |
| Administrateur fonctionnel | Paramètres, référentiels, habilitations |
| Responsable de structure | Validation hiérarchique, arbitrage |
| Initiateur de besoin | Saisie et suivi des expressions de besoin |
| Gestionnaire de crédits | Imputation, réservation, disponibilité |
| Contrôleur financier | Visa, conformité, rejet |
| Liquidateur | Service fait, calcul de la dette |
| Ordonnateur | Émission des ordres de paiement |
| Comptable / Payeur | Règlement, rapprochement |
| Responsable S&E | Réalisations, écarts performance |
| Auditeur | Piste d'audit, contrôles |
| Décideur | Tableaux de bord consolidés |
| Consultant | Lecture seule limitée |

## 3. Modules fonctionnels (22 modules — Tableau 3 CDC)

| Code | Module | Priorité lot |
|------|--------|--------------|
| M01 | Administration et sécurité | Lot 1 |
| M02 | Exercices et périodes | Lot 1 |
| M03 | Référentiel organisationnel | Lot 1 |
| M04 | Référentiel RBM/GAR | Lot 1 |
| M05 | Nomenclature budgétaire | Lot 1 |
| M06 | PAP | Lot 2 |
| M07 | Budget | Lot 2 |
| M08 | Imports | Lot 1-2 |
| M09 | Expression de besoins | Lot 3 |
| M10 | Engagement | Lot 3 |
| M11 | Liquidation | Lot 4 |
| M12 | Ordonnancement | Lot 4 |
| M13 | Paiement | Lot 4 |
| M14-M15 | Suivi budgétaire et performance | Lot 5 |
| M16 | Workflow | Transversal |
| M17 | GED | Transversal |
| M18 | Notifications | Transversal |
| M19 | Reporting et tableaux de bord | Lot 5 |
| M20 | Audit | Transversal |
| M21 | API REST | Lot 6 |
| M22 | Administration technique | Lot 6 |

## 4. Workflows et statuts (§7 CDC)

### Chaîne de la dépense
```
Besoin(validé) → Engagement(réservé/visé) → Liquidation(service fait) → Ordonnancement(émis) → Paiement(exécuté)
```

### Statuts par objet
- **Besoin** : BROUILLON, SOUMIS, EN_ARBITRAGE, VALIDÉ, REJETÉ, ANNULÉ, TRANSFORMÉ
- **Engagement** : BROUILLON, EN_CONTRÔLE, RÉSERVÉ, VISÉ, APPROUVÉ, DÉGAGÉ, ANNULÉ, CLÔTURÉ
- **Liquidation** : BROUILLON, SERVICE_FAIT, EN_CONTRÔLE, VALIDÉ, REJETÉ, ANNULÉ
- **Ordonnancement** : BROUILLON, EN_CONTRÔLE, ÉMIS, TRANSMIS, REJETÉ, ANNULÉ
- **Paiement** : À_PRENDRE_EN_CHARGE, PRIS_EN_CHARGE, EN_COURS, EXÉCUTÉ, REJETÉ_BANQUE, RAPPROCHÉ, ANNULÉ

## 5. Règles de gestion critiques (RG-001 à RG-040)

Les 40 règles du §8 CDC sont implémentées via :
- Contraintes PostgreSQL (CHECK, UNIQUE, FK RESTRICT)
- Services de domaine (`BudgetLedgerService`, `CreditReservationService`)
- Policies Laravel + matrice SoD (`sod_conflicts`)
- Transactions atomiques avec verrouillage pessimiste sur lignes budgétaires

## 6. Architecture technique retenue

| Couche | Technologie |
|--------|-------------|
| Backend | Laravel 13, PHP 8.3+ |
| Base | PostgreSQL 16 (UUID, NUMERIC, JSONB, full-text) |
| Cache/Queue/Session | Redis 7 |
| Frontend | Livewire 4 + Blade + Tailwind CSS 4 |
| API | Laravel Sanctum + OpenAPI |
| PDF | DomPDF |
| Excel/CSV | Maatwebsite Excel |
| Conteneurisation | Docker Compose |
| RBAC | Spatie Laravel Permission (étendu périmètre exercice/structure) |

### Organisation du code
```
app/
├── Actions/          # Cas d'usage atomiques
├── Enums/            # Statuts, types métier
├── Http/             # Controllers, Middleware, Requests
├── Livewire/         # Composants UI par module
├── Models/           # Eloquent
├── Policies/         # Autorisations contextuelles
├── Services/         # Logique métier (Budget, Workflow, Import...)
└── Support/          # Helpers, traits audit
```

## 7. Incohérences détectées et arbitrages

| # | Conflit | Arbitrage |
|---|---------|-----------|
| 1 | Maquettes engagement : 4 étapes (info, réservation, pièces, validation) vs CDC 3 dimensions (admin, juridique, comptable) + réservation | **CDC prioritaire** : wizard 5 étapes (info générales, réservation budgétaire, engagement juridique, engagement comptable, validation & certificat) conforme aux maquettes détaillées fournies |
| 2 | Workflow engagement maquette : 7 étapes vs statuts CDC | Fusion : workflow instance paramétrable avec étapes visibles dans timeline latérale |
| 3 | Nom application maquette « BUDGET-DEPENSE » vs GESBUDEP | **GESBUDEP** (nom officiel CDC) |
| 4 | SQLite par défaut Laravel vs PostgreSQL requis | PostgreSQL via Docker + Laragon |
| 5 | Expression besoin : 4 étapes maquette vs statuts CDC étendus | Alignement sur statuts CDC avec stepper 4 étapes UI |

## 8. Plan de réalisation incrémentale

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lot 0 | Architecture, Docker, layout UI, documentation | En cours |
| Lot 1 | Auth, RBAC, exercices, organisation, nomenclature, imports | À faire |
| Lot 2 | PAP, budget, mouvements, grand livre | À faire |
| Lot 3 | Expression besoin, réservation, engagement | À faire |
| Lot 4 | Liquidation, ordonnancement, paiement | À faire |
| Lot 5 | Suivi, reporting, tableaux de bord | À faire |
| Lot 6 | API, audit avancé, déploiement production | À faire |
