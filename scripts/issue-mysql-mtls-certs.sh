#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PKI_DIR="${MTLS_PKI_DIR:-$ROOT/.local-mtls-pki}"
[[ -f "$PKI_DIR/ca.crt" && -f "$PKI_DIR/ca.key" ]] || { echo 'Initialize/use the protected existing ALIBOZAR CA first.' >&2; exit 1; }
for identity in db wms-api order-api payment-api saga-orchestrator-api fulfillment-api pricing-api catalog-api search-api cart-api checkout-api; do
  [[ ! -e "$PKI_DIR/$identity" ]] || { echo "Refusing to overwrite existing identity: $identity" >&2; exit 1; }
  "$ROOT/scripts/mtls-pki.sh" issue "$identity"
done
printf '%s\n' 'MySQL server and ten PHP database workload certificates issued. Protect the PKI directory; never commit it.'
