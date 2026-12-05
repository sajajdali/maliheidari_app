#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/heidari_clinic}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
STAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "$BACKUP_DIR"

mysqldump \
  -h "${DB_HOST:-127.0.0.1}" \
  -P "${DB_PORT:-3306}" \
  -u "${DB_USERNAME:-root}" \
  ${DB_PASSWORD:+-p"$DB_PASSWORD"} \
  --single-transaction --quick --routines --triggers \
  "${DB_DATABASE:-heidari_clinic}" | gzip > "$BACKUP_DIR/db_${STAMP}.sql.gz"

find "$BACKUP_DIR" -type f -name 'db_*.sql.gz' -mtime +"$RETENTION_DAYS" -delete
echo "Backup written to $BACKUP_DIR/db_${STAMP}.sql.gz"
