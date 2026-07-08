# GESBUDEP — Déploiement production (Windows / PowerShell)
# Usage: .\scripts\deploy-prod.ps1

$ErrorActionPreference = "Stop"
$ComposeFile = if ($env:COMPOSE_FILE) { $env:COMPOSE_FILE } else { "docker-compose.prod.yml" }
$EnvFile = if ($env:ENV_FILE) { $env:ENV_FILE } else { ".env.production" }

Write-Host "==> GESBUDEP déploiement production"

if (-not (Test-Path $EnvFile)) {
    Write-Error "Fichier $EnvFile introuvable. Copiez .env.production.example"
}

docker compose -f $ComposeFile --env-file $EnvFile up -d --build
docker compose -f $ComposeFile exec -T app php artisan migrate --force
docker compose -f $ComposeFile exec -T app php artisan config:cache
docker compose -f $ComposeFile exec -T app php artisan route:cache
docker compose -f $ComposeFile exec -T app php artisan view:cache
docker compose -f $ComposeFile exec -T app php artisan gesbudep:health

Write-Host "==> Déploiement terminé"
