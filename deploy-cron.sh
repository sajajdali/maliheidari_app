#!/usr/bin/env bash
# Cron helper for maliheidari_app ONLY.
# Install (root crontab): * * * * * /www/wwwroot2/maliheidari_app/deploy-cron.sh
set -euo pipefail

ROOT="/www/wwwroot2/maliheidari_app"
TRIGGER="$ROOT/deploy.trigger"
DEPLOY="$ROOT/deploy.sh"

if [[ "$(pwd)" != "$ROOT" ]]; then
  cd "$ROOT" || exit 1
fi

if [[ ! -f "$TRIGGER" ]]; then
  exit 0
fi

# Remove trigger first so a long deploy does not re-fire every minute.
rm -f "$TRIGGER"

if [[ ! -x "$DEPLOY" ]]; then
  chmod 755 "$DEPLOY" || true
fi

exec "$DEPLOY"
