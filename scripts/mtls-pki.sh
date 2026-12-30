#!/usr/bin/env bash
set -Eeuo pipefail

# Local/staging PKI bootstrap only. Never commit generated private keys.
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PKI_DIR="${MTLS_PKI_DIR:-$ROOT_DIR/.local-mtls-pki}"
CA_DAYS="${MTLS_CA_DAYS:-3650}"
LEAF_DAYS="${MTLS_LEAF_DAYS:-90}"

usage() { echo "Usage: $0 init-ca | issue <service-name> | renew <service-name> | verify <service-name> | status"; }
valid_service() {
  case "$1" in
    api-gateway|rabbitmq|db|wms-api|order-api|payment-api|saga-orchestrator-api|fulfillment-api|pricing-api|catalog-api|search-api|cart-api|checkout-api|identity-api|seller-api|media-api|notification-api|customer-api|seller-finance-api|review-api|promotion-api|returns-api|analytics-api|admin-panel|wms-mtls|order-mtls|payment-mtls|saga-orchestrator-mtls|fulfillment-mtls|pricing-mtls|catalog-mtls|search-mtls|cart-mtls|checkout-mtls|identity-mtls|seller-mtls|media-mtls|notification-mtls|customer-mtls|seller-finance-mtls|review-mtls|promotion-mtls|returns-mtls|analytics-mtls) return 0 ;;
    *) echo "Unknown service identity: $1" >&2; return 1 ;;
  esac
}
require_openssl() { command -v openssl >/dev/null 2>&1 || { echo 'OpenSSL is required' >&2; exit 2; }; }

cmd="${1:-}"
require_openssl
case "$cmd" in
  init-ca)
    if [[ -e "$PKI_DIR/ca.key" || -e "$PKI_DIR/ca.crt" ]]; then
      echo "Refusing to overwrite existing CA material in $PKI_DIR" >&2; exit 1
    fi
    umask 077
    mkdir -p "$PKI_DIR"
    openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -out "$PKI_DIR/ca.key"
    cat > "$PKI_DIR/ca.cnf" <<'CNF'
[ req ]
distinguished_name = dn
x509_extensions = v3_ca
prompt = no
[ dn ]
CN = ALIBOZAR Local Development Root CA
[ v3_ca ]
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always,issuer
basicConstraints = critical,CA:true,pathlen:0
keyUsage = critical,keyCertSign,cRLSign
CNF
    openssl req -x509 -new -sha256 -days "$CA_DAYS" -key "$PKI_DIR/ca.key" -out "$PKI_DIR/ca.crt" -config "$PKI_DIR/ca.cnf"
    chmod 600 "$PKI_DIR/ca.key"; chmod 644 "$PKI_DIR/ca.crt"
    echo "Created local development CA at $PKI_DIR (private key mode 0600)."
    ;;
  issue)
    [[ $# -eq 2 ]] || { usage; exit 2; }
    service="$2"; valid_service "$service"
    [[ -f "$PKI_DIR/ca.key" && -f "$PKI_DIR/ca.crt" ]] || { echo 'Initialize CA first' >&2; exit 1; }
    dir="$PKI_DIR/$service"; [[ ! -e "$dir" ]] || { echo "Refusing to overwrite $dir" >&2; exit 1; }
    umask 077; mkdir -p "$dir"
    openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$dir/tls.key"
    openssl req -new -key "$dir/tls.key" -out "$dir/tls.csr" -subj "/CN=$service"
    cat > "$dir/extensions.cnf" <<CNF
basicConstraints=critical,CA:false
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth,clientAuth
subjectKeyIdentifier=hash
authorityKeyIdentifier=keyid,issuer
subjectAltName=@san
[san]
DNS.1=$service
DNS.2=$service.alibozar.internal
URI.1=spiffe://alibozar.local/ns/marketplace/sa/$service
CNF
    openssl x509 -req -sha256 -days "$LEAF_DAYS" -in "$dir/tls.csr" -CA "$PKI_DIR/ca.crt" -CAkey "$PKI_DIR/ca.key" -CAcreateserial -out "$dir/tls.crt" -extfile "$dir/extensions.cnf"
    chmod 600 "$dir/tls.key"; chmod 644 "$dir/tls.crt" "$dir/tls.csr" "$dir/extensions.cnf"
    rm -f "$dir/tls.csr"
    echo "Issued $service certificate (SAN DNS:$service, DNS:$service.alibozar.internal; URI SPIFFE identity)."
    ;;
  renew)
    [[ $# -eq 2 ]] || { usage; exit 2; }
    service="$2"; valid_service "$service"
    dir="$PKI_DIR/$service"
    [[ -f "$PKI_DIR/ca.key" && -f "$PKI_DIR/ca.crt" && -d "$dir" ]] || { echo 'CA or workload certificate not found' >&2; exit 1; }
    tmp="$dir/.renew-$$"; umask 077; mkdir "$tmp"
    trap 'rm -rf "$tmp"' EXIT
    openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$tmp/tls.key"
    openssl req -new -key "$tmp/tls.key" -out "$tmp/tls.csr" -subj "/CN=$service"
    cat > "$tmp/extensions.cnf" <<CNF
basicConstraints=critical,CA:false
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth,clientAuth
subjectKeyIdentifier=hash
authorityKeyIdentifier=keyid,issuer
subjectAltName=@san
[san]
DNS.1=$service
DNS.2=$service.alibozar.internal
URI.1=spiffe://alibozar.local/ns/marketplace/sa/$service
CNF
    openssl x509 -req -sha256 -days "$LEAF_DAYS" -in "$tmp/tls.csr" -CA "$PKI_DIR/ca.crt" -CAkey "$PKI_DIR/ca.key" -CAcreateserial -out "$tmp/tls.crt" -extfile "$tmp/extensions.cnf"
    openssl verify -CAfile "$PKI_DIR/ca.crt" -purpose sslserver -verify_hostname "$service" "$tmp/tls.crt" >/dev/null
    chmod 600 "$tmp/tls.key"; chmod 644 "$tmp/tls.crt"
    mv "$tmp/tls.key" "$dir/tls.key.new"; mv "$tmp/tls.crt" "$dir/tls.crt.new"
    mv "$dir/tls.key.new" "$dir/tls.key"; mv "$dir/tls.crt.new" "$dir/tls.crt"
    rm -rf "$tmp"; trap - EXIT
    echo "Renewed $service certificate with a new private key."
    ;;
  verify)
    [[ $# -eq 2 ]] || { usage; exit 2; }
    service="$2"; valid_service "$service"
    cert="$PKI_DIR/$service/tls.crt"
    [[ -f "$cert" && -f "$PKI_DIR/ca.crt" ]] || { echo 'Certificate or CA not found' >&2; exit 1; }
    openssl verify -CAfile "$PKI_DIR/ca.crt" -purpose sslserver -verify_hostname "$service" "$cert"
    openssl x509 -in "$cert" -noout -checkend 0
    ;;
  status)
    [[ -f "$PKI_DIR/ca.crt" ]] || { echo 'CA not initialized'; exit 1; }
    echo "PKI directory: $PKI_DIR"
    openssl x509 -in "$PKI_DIR/ca.crt" -noout -subject -enddate
    for cert in "$PKI_DIR"/*/tls.crt; do
      [[ -f "$cert" ]] || continue
      echo "-- ${cert%/tls.crt}"
      openssl x509 -in "$cert" -noout -subject -enddate -ext subjectAltName
    done
    ;;
  *) usage; exit 2 ;;
esac
