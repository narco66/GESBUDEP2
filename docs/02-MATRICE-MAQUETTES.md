# Matrice de correspondance Maquettes → Implémentation

| Maquette | Module | Route | Composant | Entités | Permission | Statut |
|----------|--------|-------|-----------|---------|------------|--------|
| Tableau de bord exécutif | M19 | `/dashboard/executif` | `Livewire\Dashboard\ExecutiveDashboard` | Budget, Engagements, Paiements | `dashboard.executive.view` | Planifié |
| Chaîne de la dépense (vue d'ensemble) | M14 | `/depense` | `Livewire\Depense\Overview` | Needs, Commitments, Liquidations | `depense.overview.view` | Planifié |
| Expression de besoins (liste) | M09 | `/depense/besoins` | `Livewire\Besoins\Index` | Need | `needs.view` | Planifié |
| Nouvelle expression de besoin | M09 | `/depense/besoins/create` | `Livewire\Besoins\Wizard` | Need, NeedLine | `needs.create` | Planifié |
| Détails par lignes (EB) | M09 | `/depense/besoins/{id}/lignes` | `Livewire\Besoins\LinesStep` | NeedLine | `needs.update` | Planifié |
| Engagements (liste) | M10 | `/depense/engagements` | `Livewire\Engagements\Index` | Commitment | `commitments.view` | Planifié |
| Nouvel engagement (étape 1) | M10 | `/depense/engagements/create` | `Livewire\Engagements\Wizard` | Commitment | `commitments.create` | Planifié |
| Réservation budgétaire | M10 | `.../reservation` | `Livewire\Engagements\ReservationStep` | CreditReservation | `commitments.reserve` | Planifié |
| Engagement juridique | M10 | `.../juridique` | `Livewire\Engagements\LegalStep` | Contract | `commitments.legal` | Planifié |
| Engagement comptable | M10 | `.../comptable` | `Livewire\Engagements\AccountingStep` | CommitmentLine | `commitments.account` | Planifié |
| Validation & certificat | M10 | `.../validation` | `Livewire\Engagements\ValidationStep` | Commitment | `commitments.validate` | Planifié |
| Liquidations | M11 | `/depense/liquidations` | `Livewire\Liquidations\Index` | Liquidation | `liquidations.view` | Planifié |
| Ordonnancements | M12 | `/depense/ordonnancements` | `Livewire\Ordonnancements\Index` | PaymentOrder | `payment_orders.view` | Planifié |
| Paiements | M13 | `/depense/paiements` | `Livewire\Paiements\Index` | Payment | `payments.view` | Planifié |
| Plan Annuel de Performance | M06 | `/planification/pap` | `Livewire\Pap\Index` | Pap, PapItem, RbmNode | `pap.view` | Planifié |
| Cadres logiques | M04 | `/planification/cadres-logiques` | `Livewire\Rbm\LogicalFrameworks` | RbmNode | `rbm.view` | Planifié |
| Indicateurs performance | M04 | `/planification/indicateurs` | `Livewire\Rbm\Indicators` | Indicator | `indicators.view` | Planifié |
| Budget par nature/ligne | M07 | `/budget/lignes` | `Livewire\Budget\LinesIndex` | BudgetLine | `budget.view` | Planifié |
| Exercices budgétaires | M02 | `/budget/exercices` | `Livewire\Budget\Exercises` | Exercise | `exercises.manage` | En cours |
| Nomenclature budgétaire | M05 | `/referentiels/nomenclature` | `Livewire\Referentiels\Nomenclature` | NomenclatureItem | `nomenclature.view` | Planifié |
| Sources de financement | M05 | `/referentiels/sources-financement` | `Livewire\Referentiels\FundingSources` | FundingSource | `funding_sources.view` | Planifié |
| Partenaires techniques | M05 | `/referentiels/partenaires` | `Livewire\Referentiels\Partners` | ThirdParty | `partners.view` | Planifié |
| Structure organisationnelle | M03 | `/referentiels/organisation` | `Livewire\Referentiels\Organization` | OrganizationUnit | `organization.view` | Planifié |
| Reporting & États | M19 | `/reporting` | `Livewire\Reporting\Catalog` | ReportRun | `reports.view` | Planifié |
| Catalogue des rapports | M19 | `/reporting/catalogue` | `Livewire\Reporting\Catalog` | ReportRun | `reports.view` | Planifié |
| Aperçu du rapport | M19 | `/reporting/{code}/preview` | `Livewire\Reporting\Preview` | ReportRun | `reports.export` | Planifié |
| Programmer un rapport | M19 | `/reporting/{code}/schedule` | `Livewire\Reporting\Schedule` | ReportRun | `reports.schedule` | Planifié |
| RPT-BUD-01 Situation budget | M19 | `/reporting/RPT-BUD-01` | `Reports\BudgetSituationReport` | BudgetLine | `reports.budget` | Planifié |
| RPT-BUD-02 Grand livre | M19 | `/reporting/RPT-BUD-02` | `Reports\BudgetLedgerReport` | BudgetLedgerEntry | `reports.budget` | Planifié |
| RPT-BUD-03 Crédits par structure | M19 | `/reporting/RPT-BUD-03` | `Reports\CreditsByStructureReport` | BudgetLine | `reports.budget` | Planifié |
| RPT-EXE-01 TB exécutif PDF | M19 | Export PDF | `Reports\ExecutiveDashboardPdf` | Agrégats | `reports.executive` | Planifié |
| Fiche certificat engagement | M10 | `/engagements/{id}/certificat` | PDF `EngagementCertificate` | Commitment | `commitments.print` | Planifié |
