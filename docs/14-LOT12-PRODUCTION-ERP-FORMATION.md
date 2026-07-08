# Lot 12 — Déploiement production, formation & connecteur ERP

## Périmètre livré

### 12A — Déploiement production final

| Composant | Détail |
|-----------|--------|
| `scripts/deploy-prod.sh` | Déploiement Linux (build, migrate, caches, health) |
| `scripts/deploy-prod.ps1` | Déploiement Windows / PowerShell |
| `php artisan gesbudep:health` | Vérification DB, Redis, storage, APP_KEY |
| `.env.production.example` | Variables complètes (banque, ERP, VAPID) |
| `Dockerfile.prod` | Caches déplacés au déploiement (pas au build) |
| `.github/workflows/deploy-prod.yml` | Pipeline CD manuel |

**Déploiement :**
```bash
cp .env.production.example .env.production
# Éditer APP_KEY, DB_PASSWORD, URLs, clés API
./scripts/deploy-prod.sh
```

### 12B — Connecteur ERP

| Composant | Route / détail |
|-----------|----------------|
| `MockErpConnector` | Driver dev (mock) |
| `HttpErpConnector` | API REST Sage/SAP/custom |
| Import tiers | `erp:sync --partners` |
| Export paiements | `erp:sync --payments` |
| UI admin | `/administration/integrations/connecteur-erp` |
| Webhook ERP | `POST /api/v1/webhooks/erp` |
| API | `POST /api/v1/erp/sync`, `/erp/partners/sync`, `/erp/payments/export` |

**Variables `.env` :**
```
ERP_CONNECTOR_DRIVER=mock|http
ERP_CONNECTOR_URL=https://erp.example/api/v1
ERP_CONNECTOR_API_KEY=
ERP_WEBHOOK_SECRET=
```

**Webhook ERP — payload partenaires :**
```json
{ "partners": [{ "code": "FOUR-99", "legal_name": "...", "tax_id": "..." }] }
```

Planification : `erp:sync` quotidien 07:00.

### 12C — Formation utilisateurs

| Composant | Route / détail |
|-----------|----------------|
| Centre de formation | `/formation` |
| Modules par profil | Besoin, engagement, paiement, reporting, sécurité |
| Guides PDF/MD | `docs/formation/GUIDE-*.md` |

## Permissions ajoutées

```
erp.manage, erp.sync
```

## Checklist go-live production

### Infrastructure
- [ ] `.env.production` configuré (APP_KEY, DB, Redis, SMTP)
- [ ] `./scripts/deploy-prod.sh` exécuté sans erreur
- [ ] `php artisan gesbudep:health` → tout OK
- [ ] HTTPS / reverse proxy devant l'application
- [ ] Sauvegardes PostgreSQL planifiées

### Intégrations
- [ ] Connecteur banque HTTP configuré + test sync
- [ ] Connecteur ERP configuré + test export paiements
- [ ] Webhooks banque/ERP avec secrets HMAC
- [ ] VAPID push configuré (`php artisan webpush:vapid`)

### Formation
- [ ] Session initiateurs (module besoin)
- [ ] Session comptables (module paiement)
- [ ] Session direction (module reporting)
- [ ] Comptes utilisateurs créés par rôle

## Tests

```bash
php artisan test
```

Tests Lot 12 : `tests/Feature/Lot12Test.php`

## État global GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lots 0–11 | Socle complet | ✅ |
| **Lot 12** | Production, ERP, formation | ✅ |
