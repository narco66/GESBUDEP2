# Lot 2 — PAP, Budget et Grand Livre

## Périmètre livré

| Module | Route | Composant |
|--------|-------|-----------|
| Plan Annuel de Performance | `/planification/pap` | `App\Livewire\Planification\PapIndex` |
| Cadres logiques (RBM) | `/planification/cadres-logiques` | `App\Livewire\Planification\LogicalFrameworksIndex` |
| Indicateurs de performance | `/planification/indicateurs` | `App\Livewire\Planification\IndicatorsIndex` |
| Budget par nature/ligne | `/budget/lignes` | `App\Livewire\Budget\LinesIndex` |
| Mouvements budgétaires | `/budget/mouvements` | `App\Livewire\Budget\MovementsIndex` |

## Modèles

- **RBM/PAP** : `RbmNodeType`, `RbmVersion`, `RbmNode`, `AnnualPerformancePlan`, `PapVersion`, `PapItem`, `Indicator`, `IndicatorType`, `MeasurementUnit`
- **Budget** : `Budget`, `BudgetVersion`, `BudgetLine`, `BudgetAllocation`, `BudgetMovement`, `BudgetLedgerEntry`

## Services métier

- `App\Services\Budget\BudgetLedgerService` — calcul des soldes (révisé, exécuté, réservé, disponible) et écritures grand livre
- `App\Services\Budget\BudgetMovementService` — virements/transferts avec contrôle de crédit disponible (RG-008)

## Règle RG-008

```
Disponible = Révisé − Exécuté − Réservé ± Mouvements
```

## Seeders démo

Exécutés après les référentiels Lot 1 :

1. `RbmSeeder` — cadre logique APPS (impact → activités) + 2 indicateurs
2. `PapSeeder` — PAP 2026 v1 avec coûts planifiés par activité
3. `BudgetSeeder` — 4 lignes budgétaires, dotations, écritures d'ouverture et engagements démo

## Dashboard

Le tableau de bord exécutif agrège désormais les totaux depuis `BudgetLedgerService::versionTotals()`.

## Prochaine étape — Lot 3

Chaîne de la dépense : expression de besoin, réservation de crédits, engagements.
