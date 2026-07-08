# Session go-live guidée — GESBUDEP

> **Public :** équipe DSI CEEAC, administrateurs fonctionnels, responsable déploiement  
> **Durée estimée :** 2 à 3 heures (pré-production + validation métier)  
> **Version application :** 1.0.0 · Lots 0–12 livrés

---

## Phase 0 — Prérequis (15 min)

### Environnement cible

| Composant | Version minimale | Production |
|-----------|------------------|------------|
| PHP | 8.3+ | ✅ |
| PostgreSQL | 16 | ✅ |
| Redis | 7 | ✅ (sessions, cache, queue) |
| Node.js | 20+ | Build assets uniquement |

### Comptes & accès

- Accès serveur (SSH ou Laragon pour pré-prod locale)
- Compte PostgreSQL avec droits CREATE
- SMTP institutionnel (notifications workflow)
- URL finale : `https://gesbudep.ceeac.int` (à adapter)

### État actuel environnement dev (Laragon)

Vérification locale effectuée :

```
php artisan gesbudep:health
→ database OK · redis OK · storage OK · app_key OK
→ debug_mode WARN (normal en local — désactiver en prod)
```

Base : `gesbudep2_db` · Compte démo : `narcisse.odoua@ceeac.int` / `GESBUDEP2026!`

---

## Phase 1 — Préparation configuration (20 min)

### 1.1 Fichier production

```bash
cp .env.production.example .env.production
```

Variables **obligatoires** à renseigner :

| Variable | Exemple | Notes |
|----------|---------|-------|
| `APP_KEY` | `base64:...` | `php artisan key:generate --show` |
| `APP_DEBUG` | `false` | **Critique en production** |
| `APP_URL` | `https://gesbudep.ceeac.int` | URL publique HTTPS |
| `DB_PASSWORD` | mot de passe fort | Ne jamais commiter |
| `MAIL_*` | SMTP CEEAC | Pour alertes workflow |
| `SANCTUM_STATEFUL_DOMAINS` | domaine prod | API + SPA |

### 1.2 Variables intégrations (optionnel go-live J+0)

```env
# Banque — laisser mock si pas encore connecté
BANK_CONNECTOR_DRIVER=mock

# ERP — laisser mock au go-live, basculer http plus tard
ERP_CONNECTOR_DRIVER=mock

# Push — générer avec php artisan webpush:vapid
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
```

### 1.3 Checklist pré-déploiement

- [ ] `.env.production` complété et **hors dépôt git**
- [ ] Certificat SSL prêt (Let's Encrypt ou PKI CEEAC)
- [ ] Sauvegarde PostgreSQL planifiée (pg_dump quotidien)
- [ ] Plan de rollback documenté (voir Phase 5)

---

## Phase 2 — Déploiement (30 min)

### Option A — Docker production (recommandé serveur Linux)

```bash
./scripts/deploy-prod.sh
```

Étapes exécutées par le script :
1. `docker compose -f docker-compose.prod.yml up -d --build`
2. `php artisan migrate --force`
3. Caches config / routes / views / events
4. `php artisan gesbudep:health`

### Option B — Laragon / Windows (pré-production)

```powershell
# 1. Mettre à jour .env (APP_NAME=GESBUDEP, APP_DEBUG=false pour test)
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder

# 2. Assets
npm run build

# 3. Caches (simuler prod)
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 4. Services
php artisan serve
# Terminal séparé :
php artisan queue:work
php artisan schedule:work

# 5. Health
php artisan gesbudep:health
```

### Option C — PowerShell Docker

```powershell
.\scripts\deploy-prod.ps1
```

### Validation post-déploiement

| Test | Commande / URL | Attendu |
|------|----------------|---------|
| Health Laravel | `GET /up` | HTTP 200 |
| Health API | `GET /api/v1/health` | `{"status":"ok"}` |
| Health artisan | `php artisan gesbudep:health` | Tout OK, debug_mode OK |
| Login web | `/login` | Page connexion GESBUDEP |
| Tests auto | `php artisan test` | 25/25 passent |

---

## Phase 3 — Données & sécurité (25 min)

### 3.1 Initialisation production

```bash
# Seeders essentiels (NE PAS utiliser migrate:fresh en prod existante)
php artisan db:seed --class=RolesAndPermissionsSeeder
php artisan db:seed --class=AdminUserSeeder
# Référentiels : selon stratégie (seed complet ou import réel)
```

> **Production réelle :** créer l'administrateur manuellement, importer référentiels réels (organisation, nomenclature, budget exercice courant).

### 3.2 Sécurité post go-live

- [ ] Changer le mot de passe du compte démo ou le désactiver
- [ ] Activer MFA pour les comptes administrateurs (`/profil`)
- [ ] Vérifier permissions rôles (`/administration/roles`)
- [ ] Configurer journal connexions (`/administration/connexions`)
- [ ] Tokens API : créer uniquement pour intégrations validées

### 3.3 Exercice budgétaire courant

- [ ] Exercice ouvert et défini comme courant
- [ ] Budget validé importé ou seedé
- [ ] Vérifier TB exécutif : `/dashboard/executif`

---

## Phase 4 — Recette go-live métier (45 min)

Parcourir **dans l'ordre** avec un compte administrateur :

### 4.1 Authentification & profil
| # | Action | Route | ✓ |
|---|--------|-------|---|
| 1 | Connexion | `/login` | ☐ |
| 2 | MFA (optionnel J+0) | `/profil` | ☐ |
| 3 | Push notifications | `/profil` | ☐ |

### 4.2 Chaîne de la dépense (parcours complet)
| # | Action | Route | ✓ |
|---|--------|-------|---|
| 4 | Liste besoins + scope org | `/depense/besoins` | ☐ |
| 5 | Wizard besoin 4 étapes | `/depense/besoins/{id}` | ☐ |
| 6 | Engagement 5 étapes | `/depense/engagements/{id}` | ☐ |
| 7 | Liquidation | `/depense/liquidations/{id}` | ☐ |
| 8 | Ordonnancement | `/depense/ordonnancements/{id}` | ☐ |
| 9 | Paiement + rapprochement | `/depense/paiements/{id}` | ☐ |

### 4.3 Administration & intégrations
| # | Action | Route | ✓ |
|---|--------|-------|---|
| 10 | Journal audit + export CSV | `/administration/audit` | ☐ |
| 11 | Affectations org | `/administration/affectations` | ☐ |
| 12 | Connecteur banque (sync test) | `/administration/integrations/connecteur-banque` | ☐ |
| 13 | Connecteur ERP (sync test) | `/administration/integrations/connecteur-erp` | ☐ |
| 14 | Journal intégrations | `/administration/integrations` | ☐ |

### 4.4 Pilotage & formation
| # | Action | Route | ✓ |
|---|--------|-------|---|
| 15 | TB exécutif | `/dashboard/executif` | ☐ |
| 16 | Analytique BI | `/bi/analytique` | ☐ |
| 17 | Centre formation | `/formation` | ☐ |
| 18 | Recherche globale (header) | ≥ 2 caractères | ☐ |

### 4.5 API (Postman / curl)
```bash
# Login
curl -X POST https://gesbudep.ceeac.int/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@ceeac.int","password":"***","device_name":"go-live"}'

# Budget
curl https://gesbudep.ceeac.int/api/v1/budget/summary \
  -H "Authorization: Bearer {token}"
```

| # | Endpoint | ✓ |
|---|----------|---|
| 19 | `POST /api/v1/auth/login` | ☐ |
| 20 | `GET /api/v1/budget/summary` | ☐ |
| 21 | `POST /api/v1/needs` (création) | ☐ |
| 22 | `GET /api/v1/analytics/summary` | ☐ |

---

## Phase 5 — Planification & exploitation (15 min)

### Tâches planifiées (scheduler)

| Commande | Horaire | Rôle |
|----------|---------|------|
| `reports:run-schedules` | Horaire | Rapports automatiques |
| `workflow:sla-remind` | 08:00 | Rappels workflow |
| `bank:sync` | 06:00 | Rapprochement bancaire |
| `erp:sync` | 07:00 | Sync ERP |

**Vérifier :** conteneur `gesbudep-scheduler-prod` actif ou cron :
```cron
* * * * * cd /var/www/gesbudep && php artisan schedule:run >> /dev/null 2>&1
```

### Plan de rollback

1. Arrêter les conteneurs : `docker compose -f docker-compose.prod.yml down`
2. Restaurer snapshot PostgreSQL : `pg_restore` ou dump précédent
3. Redéployer version N-1 depuis tag git
4. Invalider caches : `php artisan optimize:clear`

### Monitoring recommandé

- Alertes sur `/up` et `/api/v1/health` (uptime)
- Logs Laravel : `storage/logs/laravel.log`
- Espace disque PostgreSQL + Redis
- File queue : jobs en échec (`failed_jobs`)

---

## Phase 6 — Formation utilisateurs (30 min)

| Session | Public | Module | Durée |
|---------|--------|--------|-------|
| S1 | Initiateurs | Expression de besoin | 15 min |
| S2 | Gestionnaires / CF | Engagement & réservation | 25 min |
| S3 | Comptables | Liquidation → Paiement | 20 min |
| S4 | Direction | TB exécutif + BI | 15 min |

Guides : `docs/formation/GUIDE-*.md` · Centre in-app : `/formation`

---

## Signatures go-live

| Rôle | Nom | Date | Signature |
|------|-----|------|-----------|
| Chef de projet DSI | | | |
| Administrateur fonctionnel | | | |
| Contrôleur financier | | | |
| Représentant direction | | | |

**Décision :** ☐ Go-live autorisé · ☐ Go-live avec réserves · ☐ Report

**Réserves éventuelles :**
```
...
```

---

## Annexes

- Installation : `docs/INSTALLATION.md`
- OpenAPI : `docs/openapi.yaml`
- Clôture projet : `docs/16-CLOTURE-PROJET-GESBUDEP.md`
- Lots 0–12 : `docs/01` à `docs/14`
