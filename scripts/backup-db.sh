#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
BACKUP_DIR="${ALIBOZAR_BACKUP_DIR:-$ROOT/backups}"
RETENTION_DAYS="${ALIBOZAR_BACKUP_RETENTION_DAYS:-14}"
COMPOSE_FILES=(-f docker-compose.yml -f api-gateway/docker-compose.gateway.yml)
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
umask 077
command -v docker >/dev/null || { echo "ERROR: docker CLI is required" >&2; exit 2; }
[[ "$RETENTION_DAYS" =~ ^[0-9]+$ ]] || { echo "ERROR: retention must be integer days" >&2; exit 2; }
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
tmp="$BACKUP_DIR/.alibozar-all-$stamp.sql.gz.tmp"
out="$BACKUP_DIR/alibozar-all-$stamp.sql.gz"
meta="$out.sha256"
cleanup(){ rm -f "$tmp"; }
trap cleanup EXIT
echo "Creating logical backup from Compose MySQL service 'db'..."
docker compose "${COMPOSE_FILES[@]}" exec -T db sh -lc \
  'exec mysqldump --user=root --password="$MYSQL_ROOT_PASSWORD" --all-databases --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4' \
  | gzip -c > "$tmp"
gzip -t "$tmp"
mv "$tmp" "$out"
(
  cd "$BACKUP_DIR"
  sha256sum "$(basename "$out")" > "$(basename "$meta")"
)
chmod 600 "$out" "$meta"
find "$BACKUP_DIR" -maxdepth 1 -type f -name 'alibozar-all-*.sql.gz' -mtime +"$RETENTION_DAYS" -print -delete
find "$BACKUP_DIR" -maxdepth 1 -type f -name 'alibozar-all-*.sql.gz.sha256' -mtime +"$RETENTION_DAYS" -delete
echo "BACKUP_OK file=$out"
