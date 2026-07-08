# Lot 3 — Expression de besoin, Réservation, Engagement

## Périmètre livré

| Module | Route | Composant |
|--------|-------|-----------|
| Vue d'ensemble chaîne dépense | `/depense` | `App\Livewire\Depense\Overview` |
| Expression de besoins | `/depense/besoins` | `App\Livewire\Besoins\Index` |
| Engagements | `/depense/engagements` | `App\Livewire\Engagements\Index` |

> Liquidation, ordonnancement et paiement → **Lot 4**

## Modèles

- `Need`, `NeedLine` — expression de besoin et lignes détaillées
- `Commitment`, `CommitmentLine` — engagement et imputation budgétaire
- `CreditReservation` — réservation de crédits (liée à `CommitmentLine`)
- Modèles Lot 4 préparés : `Liquidation`, `PaymentOrder`, `Payment`

## Services métier

| Service | Rôle |
|---------|------|
| `NeedService` | Création, soumission, approbation/rejet |
| `CreditReservationService` | Réservation avec contrôle de disponibilité (verrou pessimiste) |
| `CommitmentService` | Création depuis besoin approuvé, réservation globale, visa + écritures |
| `BudgetLedgerService::postEngagementEntry()` | Écriture d'engagement au grand livre |

## Workflow implémenté

```
Besoin (brouillon) → soumis → approuvé → Engagement (brouillon)
    → réservation crédits → visé → écriture engagement + besoin transformé
```

## Seeder démo

`ExpenditureChainSeeder` (après admin) :

- 3 fournisseurs (`FOUR-001` à `FOUR-003`)
- EB-2026-0001 : soumis (en validation)
- EB-2026-0002 : approuvé
- EB-2026-0003 : brouillon
- ENG-2026-0001 : engagement réservé sur EB-2026-0002

## Permissions utilisées

- `needs.view`, `needs.create`, `needs.update`, `needs.validate`
- `commitments.view`, `commitments.create`, `commitments.reserve`, `commitments.validate`

## Prochaine étape — Lot 4

Liquidation, ordonnancement et paiement.
