# Lot 9 — Intégrations, RBAC périmètre org & recette UAT

## Périmètre livré

### 9A — RBAC périmètre organisationnel

| Composant | Détail |
|-----------|--------|
| `OrganizationScopeService` | Filtre les besoins par `organization_unit_id` selon les affectations actives |
| Affectations utilisateurs | `/administration/affectations` |
| Postes | `PositionSeeder` (DIR, CD, CF, GC, INIT) |
| Permission | `assignments.manage` |

**Rôles sans filtre (accès global) :** administrateur, administrateur_fonctionnel, auditeur, decideur.

**Application du scope :** liste besoins (UI + API), recherche globale.

### 9B — Audit renforcé

| Composant | Route / détail |
|-----------|----------------|
| Hash chain SHA-256 | `AuditService::log()` — chaîne `GENESIS → log₁ → log₂…` |
| Export CSV audit | `GET /administration/audit/export` |
| Historique statuts | `/administration/historique-statuts` |

### 9C — Intégrations & API

| Endpoint | Méthode | Description |
|----------|---------|-------------|
| `/api/v1/needs` | POST | Création d'un besoin (avec contrôle périmètre org) |
| `/api/v1/payments` | GET | Liste des paiements |
| Export rapprochement bancaire | `GET /depense/paiements/export/rapprochement` | CSV pour rapprochement |

OpenAPI : `docs/openapi.yaml` (endpoints Lot 9).

### 9D — UI compléments

| Composant | Détail |
|-----------|--------|
| Recherche globale | `<livewire:global-search />` dans l'en-tête |
| Fiche paiement | `/depense/paiements/{payment}` |

## Permissions ajoutées

```
assignments.manage
```

## Checklist UAT (recette)

### RBAC périmètre

- [ ] Se connecter en **initiateur** avec affectation sur une structure
- [ ] Vérifier que seuls les besoins de cette structure apparaissent dans `/depense/besoins`
- [ ] Vérifier qu'un administrateur voit tous les besoins
- [ ] Créer une affectation via `/administration/affectations`

### Audit

- [ ] Consulter le journal d'audit — colonne hash visible
- [ ] Exporter le CSV audit — vérifier colonne Hash
- [ ] Consulter l'historique des statuts avec filtre par entité

### API & intégrations

- [ ] `POST /api/v1/needs` avec token Sanctum — création OK
- [ ] `POST /api/v1/needs` avec structure hors périmètre — erreur 422
- [ ] `GET /api/v1/payments` — liste paginée
- [ ] Export rapprochement bancaire CSV depuis la page Paiements

### Recherche & fiches

- [ ] Recherche globale (≥ 2 caractères) — besoins, engagements, paiements
- [ ] Ouvrir une fiche paiement depuis la liste ou la recherche
- [ ] Rapprocher un paiement depuis la fiche

## Tests automatisés

```bash
php artisan test
```

Tests Lot 9 : `tests/Feature/Lot9Test.php` (scope org, hash chain audit).

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–8 | Socle complet | ✅ |
| **Lot 9** | RBAC org, audit, API write, recette | ✅ |
