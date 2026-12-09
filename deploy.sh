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

# Reverb/Echo build-time vars: prefer backend/.env REVERB_* so SPA key/host match the API.
env_get() {
  local key="$1" file="$ROOT/backend/.env" line=""
  [[ -f "$file" ]] || return 0
  line="$(grep -E "^${key}=" "$file" | tail -n1 || true)"
  [[ -n "$line" ]] || return 0
  printf '%s' "${line#*=}" | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}
if [[ -z "${VITE_REVERB_APP_KEY:-}" ]]; then
  VITE_REVERB_APP_KEY="$(env_get REVERB_APP_KEY || true)"
fi
if [[ -z "${VITE_REVERB_HOST:-}" ]]; then
  _reverb_host="$(env_get REVERB_HOST || true)"
  # Ignore loopback — that is for local Reverb bind, not the public WSS hostname.
  if [[ -n "$_reverb_host" && "$_reverb_host" != "127.0.0.1" && "$_reverb_host" != "localhost" ]]; then
    VITE_REVERB_HOST="$_reverb_host"
  fi
fi
if [[ -z "${VITE_REVERB_SCHEME:-}" ]]; then
  VITE_REVERB_SCHEME="$(env_get REVERB_SCHEME || true)"
fi
if [[ -z "${VITE_REVERB_PORT:-}" ]]; then
  _reverb_port="$(env_get REVERB_PORT || true)"
  # Ignore local 8080 when building for public HTTPS (nginx terminates TLS on 443).
  if [[ -n "$_reverb_port" && "$_reverb_port" != "8080" ]]; then
    VITE_REVERB_PORT="$_reverb_port"
  fi
fi
export VITE_REVERB_APP_KEY="${VITE_REVERB_APP_KEY:-heidari}"
export VITE_REVERB_HOST="${VITE_REVERB_HOST:-api.maliheidari.ir}"
export VITE_REVERB_PORT="${VITE_REVERB_PORT:-443}"
export VITE_REVERB_SCHEME="${VITE_REVERB_SCHEME:-https}"
export VITE_BROADCAST_AUTH_URL="${VITE_BROADCAST_AUTH_URL:-https://api.maliheidari.ir/broadcasting/auth}"
log "frontend API bases: panel=$VITE_PANEL_API_BASE client=$VITE_API_BASE"
log "frontend Reverb: host=$VITE_REVERB_HOST port=$VITE_REVERB_PORT scheme=$VITE_REVERB_SCHEME key_set=$([[ -n "$VITE_REVERB_APP_KEY" ]] && echo yes || echo no)"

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
