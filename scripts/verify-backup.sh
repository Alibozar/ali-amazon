#!/usr/bin/env bash
set -Eeuo pipefail
file="${1:-}"
if [[ -z "$file" || ! -f "$file" ]]; then echo "Usage: $0 <backup.sql.gz>" >&2; exit 2; fi
command -v gzip >/dev/null
command -v sha256sum >/dev/null
gzip -t "$file"
if [[ -f "$file.sha256" ]]; then
  (cd "$(dirname "$file")" && sha256sum -c "$(basename "$file").sha256")
else
  echo "ERROR: checksum sidecar missing; integrity cannot be verified" >&2
  exit 3
fi
echo "BACKUP_VERIFY_PASS file=$file"
