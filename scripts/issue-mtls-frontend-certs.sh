#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PKI_SCRIPT="$ROOT/scripts/mtls-pki.sh"
command -v python3 >/dev/null 2>&1 || { echo 'python3 is required' >&2; exit 2; }
[[ -f "${MTLS_PKI_DIR:-$ROOT/.local-mtls-pki}/ca.crt" && -f "${MTLS_PKI_DIR:-$ROOT/.local-mtls-pki}/ca.key" ]] || { echo 'Initialize the protected CA first; this script never creates or overwrites a CA.' >&2; exit 1; }
while IFS= read -r service; do
  [[ -n "$service" ]] || continue
  if [[ -f "${MTLS_PKI_DIR:-$ROOT/.local-mtls-pki}/$service/tls.crt" ]]; then
    echo "Certificate already exists for $service; refusing overwrite." >&2
    exit 1
  fi
  "$PKI_SCRIPT" issue "$service"
done < <(python3 - "$ROOT" <<'PY'
import sys, yaml
from pathlib import Path
root=Path(sys.argv[1])
for name in yaml.safe_load((root/'docker-compose.mtls-frontends.yml').read_text())['services']:
    print(name)
PY
)
echo 'Issued all PHP mTLS frontend workload certificates. Protect the PKI directory and do not commit it.'
