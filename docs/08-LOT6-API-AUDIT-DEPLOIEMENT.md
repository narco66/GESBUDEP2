# Lot 6 — API REST, Audit avancé & Déploiement production

## Périmètre livré

### API REST (Sanctum)

| Méthode | Endpoint | Permission |
|---------|----------|------------|
| GET | `/api/v1/health` | Public |
| POST | `/api/v1/auth/login` | Public (throttle) |
| GET | `/api/v1/auth/me` | Authentifié |
| POST | `/api/v1/auth/logout` | Authentifié |
| GET | `/api/v1/exercises` | `exercises.manage` |
| GET | `/api/v1/exercises/current` | Authentifié |
| GET | `/api/v1/budget/summary` | `budget.view` |
| GET | `/api/v1/budget/lines` | `budget.view` |
| GET | `/api/v1/needs` | `needs.view` |
| GET | `/api/v1/needs/{id}` | `needs.view` |
| GET | `/api/v1/commitments` | `commitments.view` |
| GET | `/api/v1/commitments/{id}` | `commitments.view` |
| GET | `/api/v1/reports` | `reports.view` |
| GET | `/api/v1/reports/{code}` | Selon rapport |
| GET | `/api/v1/audit-logs` | `audit.view` |

**En-tête optionnel :** `X-Exercise-Id` (UUID) pour cibler un exercice.

**Authentification :**
```bash
curl -X POST http://localhost:8080/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"narcisse.odoua@ceeac.int","password":"GESBUDEP2026!","device_name":"postman"}'

curl http://localhost:8080/api/v1/budget/summary \
  -H "Authorization: Bearer {token}"
```

Spécification OpenAPI : [`docs/openapi.yaml`](openapi.yaml)

### Audit avancé

- **`AuditService`** — journalisation centralisée
- **`AuditableObserver`** — traçage automatique (création, modification, suppression) sur :
  - Need, Commitment, User, BudgetMovement, Liquidation, Payment
- **Écran admin** : `/administration/audit`
- **API** : `/api/v1/audit-logs`

### Déploiement production

| Fichier | Rôle |
|---------|------|
| `docker-compose.prod.yml` | Stack production (app, queue, scheduler, PG, Redis) |
| `docker/Dockerfile.prod` | Image optimisée (no-dev, assets compilés, caches) |
| `.env.production.example` | Variables production |

**Déploiement :**
```bash
cp .env.production.example .env.production
# Éditer APP_KEY, DB_PASSWORD, APP_URL
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --force
```

Healthchecks : `/up` (Laravel) · `/api/v1/health` (JSON)

## Architecture complète GESBUDEP

| Lot | Contenu | Statut |
|-----|---------|--------|
| Lot 0 | Architecture, Docker, UI | ✅ |
| Lot 1 | Référentiels | ✅ |
| Lot 2 | PAP, Budget, Grand livre | ✅ |
| Lot 3 | Besoins, Engagements | ✅ |
| Lot 4 | Liquidation, Paiement | ✅ |
| Lot 5 | Reporting, TB exécutif | ✅ |
| Lot 6 | API, Audit, Production | ✅ |

## Lot 7 — Workflow, GED & Notifications

Documentation : `docs/09-LOT7-WORKFLOW-GED-NOTIFICATIONS.md`

- Fiches détaillées : `/depense/besoins/{id}`, `/depense/engagements/{id}`
- GED admin : `/administration/documents`
- Tokens API : `/administration/tokens-api`
