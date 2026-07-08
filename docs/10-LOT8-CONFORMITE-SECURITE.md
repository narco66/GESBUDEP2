# Lot 8 — Conformité maquettes, sécurité & industrialisation

## Périmètre livré

### 8A — Wizards & contrats

| Fonctionnalité | Route |
|----------------|-------|
| Wizard besoin (4 étapes) | `/depense/besoins/{need}` |
| Wizard engagement (5 étapes) | `/depense/engagements/{commitment}` |
| Fiche liquidation | `/depense/liquidations/{id}` |
| Fiche ordonnancement | `/depense/ordonnancements/{id}` |
| Module contrats | Table `contracts` + `ContractService` |

**Étapes engagement :** Informations → Réservation → Juridique (contrat) → Comptable → Validation

**Statuts CDC :** `in_review` (soumission besoin), `in_control` (engagement juridique/comptable)

### 8B — Sécurité & gouvernance

| Composant | Route / détail |
|-----------|----------------|
| MFA TOTP | `pragmarx/google2fa` — étape MFA à la connexion |
| Journal connexions | `/administration/connexions` |
| Rôles & permissions | `/administration/roles` |
| Délégations | `/administration/delegations` |

### 8C — Automatisation

| Commande | Planification |
|----------|---------------|
| `reports:run-schedules` | Horaire (`routes/console.php`) |
| `workflow:sla-remind` | Quotidien 08:00 |

Notifications workflow : canal **database + mail** (si SMTP configuré).

### 8D — Qualité

- Tests Feature : `tests/Feature/ApiAuthTest.php`, `NeedWorkflowTest.php`
- CI : `.github/workflows/ci.yml`

## Permissions ajoutées

```
commitments.legal, commitments.account
login_logs.view, delegations.manage
```

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–7 | Socle complet | ✅ |
| **Lot 8** | Maquettes, sécurité, industrialisation | ✅ |
