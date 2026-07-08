#!/usr/bin/env bash
# GESBUDEP — Script de déploiement production
# Usage: ./scripts/deploy-prod.sh

set -euo pipefail

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
ENV_FILE="${ENV_FILE:-.env.production}"

echo "==> GESBUDEP déploiement production"

if [ ! -f "$ENV_FILE" ]; then
  echo "Erreur: $ENV_FILE introuvable. Copiez .env.production.example"
  exit 1
fi

echo "==> Build & démarrage des conteneurs"
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" up -d --build

echo "==> Migrations"
docker compose -f "$COMPOSE_FILE" exec -T app php artisan migrate --force

echo "==> Optimisation caches"
docker compose -f "$COMPOSE_FILE" exec -T app php artisan config:cache
docker compose -f "$COMPOSE_FILE" exec -T app php artisan route:cache
docker compose -f "$COMPOSE_FILE" exec -T app php artisan view:cache
docker compose -f "$COMPOSE_FILE" exec -T app php artisan event:cache

echo "==> Health check"
docker compose -f "$COMPOSE_FILE" exec -T app php artisan gesbudep:health

echo "==> Déploiement terminé"
echo "    URL: $(grep APP_URL "$ENV_FILE" | cut -d= -f2-)"
echo "    Health: /up · /api/v1/health"
