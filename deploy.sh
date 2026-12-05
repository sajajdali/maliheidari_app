#!/usr/bin/env bash
# Production deploy for maliheidari_app ONLY.
# Safe for shared aaPanel hosts: never restarts mysql/nginx globally.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"

if [[ "$ROOT" != "/www/wwwroot2/maliheidari_app" ]]; then
  echo "ERROR: Refuse to run outside /www/wwwroot2/maliheidari_app (cwd=$ROOT)" >&2
  exit 1
fi

LOCK="$ROOT/deploy.lock"
LOG="$ROOT/deploy.log"
PHP83="/www/server/php/83/bin/php"
COMPOSER_BIN="$(command -v composer || true)"
PHP_FPM_INIT="/etc/init.d/php-fpm-83"

exec 9>"$LOCK"
if ! flock -n 9; then
  echo "$(date -Is) deploy already running; skip" | tee -a "$LOG"
  exit 0
fi

log() { echo "$(date -Is) $*" | tee -a "$LOG"; }

log "=== deploy start ==="

# Prefer aaPanel PHP 8.3 for Laravel 12; fall back to php on PATH if missing.
if [[ -x "$PHP83" ]]; then
  PHP="$PHP83"
else
  PHP="$(command -v php)"
  log "WARN: PHP 8.3 binary missing; using $PHP"
fi

if [[ -z "$COMPOSER_BIN" ]]; then
  log "ERROR: composer not found"
  exit 1
fi

log "git pull --ff-only origin main"
git fetch origin main
git pull --ff-only origin main

log "composer install --no-dev"
cd "$ROOT/backend"
"$PHP" "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction

# Frontend: prefer pnpm; install via corepack/npm if missing (local to deploy, not global site change).
cd "$ROOT/frontend"
if ! command -v pnpm >/dev/null 2>&1; then
  log "pnpm missing; enabling via corepack"
  if command -v corepack >/dev/null 2>&1; then
    corepack enable || true
    corepack prepare pnpm@latest --activate || true
  fi
fi
if ! command -v pnpm >/dev/null 2>&1; then
  log "pnpm still missing; npm install -g pnpm (server tool)"
  npm install -g pnpm --silent
fi

log "pnpm install + build client/panel"
pnpm install --frozen-lockfile
pnpm run build

cd "$ROOT/backend"
if [[ ! -f .env ]]; then
  log "WARN: backend/.env missing — copy from .env.example and configure before migrate"
  log "=== deploy finished (skipped migrate/optimize; no .env) ==="
  exit 0
fi

log "php artisan migrate --force"
"$PHP" artisan migrate --force

log "optimize caches"
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan event:cache || true

# Restart ONLY this host's PHP 8.3-FPM (aaPanel). Never touch mysql/nginx.
if [[ -x "$PHP_FPM_INIT" ]]; then
  log "restart php-fpm-83 (site PHP pool only)"
  "$PHP_FPM_INIT" restart
else
  log "WARN: $PHP_FPM_INIT not found; skip php-fpm restart"
fi

log "=== deploy finished OK ==="
