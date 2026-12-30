#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
export MTLS_PKI_DIR="$TMP/pki"
"$ROOT/scripts/mtls-pki.sh" init-ca >/dev/null
"$ROOT/scripts/mtls-pki.sh" issue api-gateway >/dev/null
"$ROOT/scripts/mtls-pki.sh" issue checkout-api >/dev/null
"$ROOT/scripts/mtls-pki.sh" verify api-gateway >/dev/null
"$ROOT/scripts/mtls-pki.sh" verify checkout-api >/dev/null
(
  cd "$ROOT/api-gateway"
  go test ./...
)
printf 'PASS Gateway mTLS TLS 1.3 configuration, required verified client certificates, CA loading, missing-input rejection, and PKI workload fixtures\n'
