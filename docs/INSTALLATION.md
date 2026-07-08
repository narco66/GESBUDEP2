# GESBUDEP — Guide d'installation

## Prérequis

- PHP 8.3+
- Composer 2
- Node.js 20+
- PostgreSQL 16 (production) ou SQLite (développement local)
- Redis 7 (sessions, cache, files d'attente)

## Installation locale (Laragon)

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configurer `.env` pour PostgreSQL :

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=gesbudep
DB_USERNAME=gesbudep
DB_PASSWORD=secret
```

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

## Installation Docker

```bash
docker compose up -d --build
docker compose exec app php artisan migrate --seed
```

Application : http://localhost:8080

## API REST

Documentation : `docs/08-LOT6-API-AUDIT-DEPLOIEMENT.md` · OpenAPI : `docs/openapi.yaml`

```bash
# Obtenir un token
curl -X POST http://localhost:8080/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"narcisse.odoua@ceeac.int","password":"GESBUDEP2026!"}'

# Synthèse budgétaire
curl http://localhost:8080/api/v1/budget/summary \
  -H "Authorization: Bearer VOTRE_TOKEN"
```

## Déploiement production

```bash
cp .env.production.example .env.production
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## Compte administrateur de démonstration

- **E-mail** : narcisse.odoua@ceeac.int
- **Identifiant** : nodoua
- **Mot de passe** : GESBUDEP2026!

## Structure du projet

Voir `docs/01-ANALYSE-PRELIMINAIRE.md` pour l'architecture complète.
