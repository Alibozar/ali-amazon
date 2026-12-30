#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
file="${1:-}"
if [[ -z "$file" || ! -f "$file" ]]; then echo "Usage: $0 <backup.sql.gz>" >&2; exit 2; fi
if [[ "${ALIBOZAR_CONFIRM_RESTORE:-}" != "YES" ]]; then
  echo "REFUSED: set ALIBOZAR_CONFIRM_RESTORE=YES after confirming target and downtime." >&2
  exit 4
fi
"$ROOT/scripts/verify-backup.sh" "$file"
command -v docker >/dev/null || { echo "ERROR: docker CLI is required" >&2; exit 2; }
echo "WARNING: restoring an --all-databases dump overwrites matching schemas and data in the target MySQL instance."
echo "Target is the Compose service 'db'. Stop application writers and verify backup/target identity before proceeding."
gzip -dc "$file" | docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml exec -T db sh -lc \
  'exec mysql --user=root --password="$MYSQL_ROOT_PASSWORD"'
echo "RESTORE_COMMAND_COMPLETED; run application smoke tests and verify row counts."
