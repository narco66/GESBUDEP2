# Lot 1 — Référentiels fiables

## Modules livrés

| Module | Route | Statut |
|--------|-------|--------|
| Exercices budgétaires | `/budget/exercices` | CRUD complet |
| Structure organisationnelle | `/referentiels/organisation` | Arborescence + CRUD |
| Nomenclature budgétaire | `/referentiels/nomenclature` | Arborescence + CRUD |
| Sources de financement | `/referentiels/sources-financement` | CRUD + KPI |
| Partenaires PTF | `/referentiels/partenaires` | CRUD + KPI |
| Administration utilisateurs | `/administration/utilisateurs` | CRUD + rôles RBAC |
| Importation référentiels | `/administration/importation` | CSV/JSON + rapport |

## Données de démonstration (seeders)

- 5 départements CEEAC + DSI + DRH
- Nomenclature chapitres 60 et 2 (avec lignes)
- 5 sources de financement
- 7 partenaires techniques et financiers
- Exercice 2026 courant

## Import CSV

Téléchargez le modèle depuis l'écran d'import. Formats supportés : CSV (séparateur `;`) et JSON.

Exemple organisation :
```csv
code;label;type_code;parent_code;short_label
DSI;Direction des Systèmes d'Information;direction;50;DSI
```

## Permissions

- `exercises.manage`, `organization.view/manage`, `nomenclature.view/manage`
- `funding_sources.view/manage`, `partners.view/manage`
- `users.manage`, `imports.manage`
