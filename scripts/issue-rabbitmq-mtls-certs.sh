#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PKI_SCRIPT="$ROOT/scripts/mtls-pki.sh"
PKI_DIR="${MTLS_PKI_DIR:-$ROOT/.local-mtls-pki}"
[[ -f "$PKI_DIR/ca.crt" && -f "$PKI_DIR/ca.key" ]] || { echo 'Initialize the protected CA first.' >&2; exit 1; }
for identity in rabbitmq order-api payment-api saga-orchestrator-api fulfillment-api; do
  [[ ! -e "$PKI_DIR/$identity" ]] || { echo "Refusing to overwrite existing identity: $identity" >&2; exit 1; }
  "$PKI_SCRIPT" issue "$identity"
done
printf '%s\n' 'RabbitMQ broker and four workload certificates issued. Protect the PKI directory; never commit it.'
