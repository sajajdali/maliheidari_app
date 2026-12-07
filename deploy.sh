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

# Frontend: use preinstalled pnpm only (never download/install tooling on production).
cd "$ROOT/frontend"
if ! command -v pnpm >/dev/null 2>&1; then
  log "ERROR: pnpm not found on PATH. Install/approve tooling separately — refuse to auto-install on production."
  exit 1
fi
PNPM_BIN="$(command -v pnpm)"

# aaPanel may drop immutable .user.ini into dist/; Vite emptyDir then fails (ENOTDIR/EPERM).
for spa_dist in \
  "$ROOT/frontend/apps/client/dist/.user.ini" \
  "$ROOT/frontend/apps/panel/dist/.user.ini"
do
  if [[ -e "$spa_dist" ]]; then
    chattr -i "$spa_dist" 2>/dev/null || true
    rm -f "$spa_dist" || true
    log "removed aaPanel dist .user.ini: $spa_dist"
  fi
done

# Ensure SPA builds call the API host (relative /panel/v1 on the panel domain returns HTML).
export VITE_PANEL_API_BASE="${VITE_PANEL_API_BASE:-https://api.maliheidari.ir/panel/v1}"
export VITE_API_BASE="${VITE_API_BASE:-https://api.maliheidari.ir/client/v1}"
log "frontend API bases: panel=$VITE_PANEL_API_BASE client=$VITE_API_BASE"

log "pnpm install + build client/panel"
"$PNPM_BIN" install --frozen-lockfile
"$PNPM_BIN" run build

cd "$ROOT/backend"
if [[ ! -f .env ]]; then
  log "WARN: backend/.env missing — copy from .env.example and configure before migrate"
  log "=== deploy finished (skipped migrate/optimize; no .env) ==="
  exit 0
fi

log "php artisan migrate --force"
"$PHP" artisan migrate --force

# Phone notifications: create VAPID keys once (never replaced on later deploys).
log "php artisan push:vapid (only if missing)"
"$PHP" artisan push:vapid || log "WARN: push:vapid failed — phone notifications stay off until keys exist"

# Writable storage for uploads (this project only) + public/storage symlink.
mkdir -p \
  storage/app/public \
  storage/app/private \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/framework/testing \
  storage/logs \
  bootstrap/cache
chown -R www:www storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \; || true
if [[ ! -L public/storage ]]; then
  log "php artisan storage:link"
  "$PHP" artisan storage:link
fi
chown -h www:www public/storage 2>/dev/null || true

log "optimize caches"
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan event:cache || true

# Release deploy.lock BEFORE php-fpm restart. Otherwise FPM workers inherit FD 9
# and future cron deploys see "deploy already running; skip" forever.
flock -u 9 2>/dev/null || true
exec 9>&- || true

# Restart ONLY this host's PHP 8.3-FPM (aaPanel). Never touch mysql/nginx.
if [[ -x "$PHP_FPM_INIT" ]]; then
  log "restart php-fpm-83 (site PHP pool only)"
  "$PHP_FPM_INIT" restart
else
  log "WARN: $PHP_FPM_INIT not found; skip php-fpm restart"
fi

log "=== deploy finished OK ==="
