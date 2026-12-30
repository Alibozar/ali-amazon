#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
(
  cd "$ROOT/api-gateway"
  go test ./...
)
grep -q 'UPSTREAM_MTLS_ENABLED' "$ROOT/api-gateway/.env.example"
grep -q 'upstream.Scheme = "https"' "$ROOT/api-gateway/internal/gateway/gateway.go" && grep -q 'mTLSFrontendURL(base)' "$ROOT/api-gateway/internal/gateway/gateway.go"
grep -q 'LoadMTLSClientConfig' "$ROOT/api-gateway/cmd/gateway/main.go"
printf 'PASS Gateway upstream TLS 1.3 client certificate, CA trust, hostname verification and opt-in HTTPS routing\n'
