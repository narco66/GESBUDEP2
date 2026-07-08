# Guide comptable — Paiement & rapprochement

## Objectif
Exécuter les paiements et rapprocher avec la banque ou l'ERP.

## Parcours
1. **Ordonnancements émis** — Chaîne de la dépense → Paiements → « Exécuter un paiement »
2. **Saisie** — Montant, date, référence bancaire, compte bénéficiaire
3. **Rapprochement manuel** — Bouton « Rapprocher » sur la fiche paiement
4. **Import relevé CSV** — Administration → Intégrations → Import relevé
5. **Connecteur banque** — Sync automatique quotidienne (`bank:sync`)

## Intégrations
- Export rapprochement CSV depuis la page Paiements
- Connecteur ERP : export écritures comptables (`erp:sync --payments`)

## Durée estimée : 20 minutes
