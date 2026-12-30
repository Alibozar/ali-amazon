#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
export MTLS_PKI_DIR="$TMP/pki"
"$ROOT/scripts/mtls-pki.sh" init-ca >/dev/null
"$ROOT/scripts/mtls-pki.sh" issue checkout-api >/dev/null
"$ROOT/scripts/mtls-pki.sh" verify checkout-api >/dev/null
[[ "$(stat -c '%a' "$MTLS_PKI_DIR/ca.key")" == 600 ]]
[[ "$(stat -c '%a' "$MTLS_PKI_DIR/checkout-api/tls.key")" == 600 ]]
openssl x509 -in "$MTLS_PKI_DIR/checkout-api/tls.crt" -noout -ext subjectAltName | grep -q 'DNS:checkout-api'
openssl x509 -in "$MTLS_PKI_DIR/checkout-api/tls.crt" -noout -ext extendedKeyUsage | grep -q 'TLS Web Server Authentication, TLS Web Client Authentication'
if "$ROOT/scripts/mtls-pki.sh" issue unknown-service >/dev/null 2>&1; then echo 'unknown identity unexpectedly accepted' >&2; exit 1; fi
if "$ROOT/scripts/mtls-pki.sh" issue checkout-api >/dev/null 2>&1; then echo 'overwrite unexpectedly accepted' >&2; exit 1; fi
openssl req -x509 -newkey rsa:2048 -nodes -keyout "$TMP/rogue.key" -out "$TMP/rogue-ca.pem" -days 1 -subj '/CN=Rogue Test CA' >/dev/null 2>&1
if openssl verify -CAfile "$TMP/rogue-ca.pem" "$MTLS_PKI_DIR/checkout-api/tls.crt" >/dev/null 2>&1; then echo 'unknown CA unexpectedly trusted' >&2; exit 1; fi
if openssl verify -CAfile "$MTLS_PKI_DIR/ca.crt" -verify_hostname wrong-service "$MTLS_PKI_DIR/checkout-api/tls.crt" >/dev/null 2>&1; then echo 'wrong SAN unexpectedly trusted' >&2; exit 1; fi
old_key_hash="$(sha256sum "$MTLS_PKI_DIR/checkout-api/tls.key" | cut -d' ' -f1)"
"$ROOT/scripts/mtls-pki.sh" renew checkout-api >/dev/null
new_key_hash="$(sha256sum "$MTLS_PKI_DIR/checkout-api/tls.key" | cut -d' ' -f1)"
[[ "$old_key_hash" != "$new_key_hash" ]]
"$ROOT/scripts/mtls-pki.sh" verify checkout-api >/dev/null
printf 'PASS local CA, workload cert, SAN/EKU, permissions, unknown identity, wrong SAN, unknown CA, overwrite protection and key-rotating renewal\n'
