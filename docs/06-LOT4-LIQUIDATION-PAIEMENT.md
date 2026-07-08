# Lot 4 — Liquidation, Ordonnancement, Paiement

## Périmètre livré

| Module | Route | Composant |
|--------|-------|-----------|
| Liquidations | `/depense/liquidations` | `App\Livewire\Liquidations\Index` |
| Ordonnancements | `/depense/ordonnancements` | `App\Livewire\Ordonnancements\Index` |
| Paiements | `/depense/paiements` | `App\Livewire\Paiements\Index` |

## Services métier

| Service | Rôle |
|---------|------|
| `LiquidationService` | Service fait depuis engagement visé, validation/rejet |
| `PaymentOrderService` | Ordonnancement depuis liquidation validée, émission |
| `PaymentService` | Exécution du paiement, écritures grand livre, rapprochement |
| `BudgetLedgerService::postPaymentEntry()` | Écriture de paiement (KPI « payé ») |

## Workflow complet

```
Engagement (visé) → Liquidation (service fait → validée)
    → Ordonnancement (brouillon → émis) → Paiement (exécuté → rapproché)
```

## Règles budgétaires

- **Disponible** = révisé − engagé − réservé (les paiements ne réduisent pas à nouveau le disponible)
- **Engagé** = écritures `engagement` du grand livre
- **Payé** = écritures `payment` du grand livre
- **Liquidé** = somme des liquidations validées (suivi métier)

## Seeder démo

`ExpenditureSettlementSeeder` :

- Visa **ENG-2026-0001** (réservé → approuvé)
- Compte bancaire fournisseur FOUR-002
- **LIQ-2026-0001** validée (12,7 M FCFA)
- **ORD-2026-0001** émis
- **PAY-2026-0001** exécuté et rapproché

## Prochaine étape — Lot 5

Reporting, tableaux de bord avancés et suivi performance.
