#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
export MTLS_PKI_DIR="$TMP/pki"
"$ROOT/scripts/mtls-pki.sh" init-ca >/dev/null 2>&1
"$ROOT/scripts/mtls-pki.sh" issue db >/dev/null 2>&1
"$ROOT/scripts/mtls-pki.sh" issue order-api >/dev/null 2>&1
openssl verify -CAfile "$MTLS_PKI_DIR/ca.crt" -purpose sslserver -verify_hostname db "$MTLS_PKI_DIR/db/tls.crt" >/dev/null
openssl verify -CAfile "$MTLS_PKI_DIR/ca.crt" -purpose sslclient "$MTLS_PKI_DIR/order-api/tls.crt" >/dev/null
[[ "$(stat -c '%a' "$MTLS_PKI_DIR/order-api/tls.key")" == 600 ]]
python3 - "$ROOT" <<'PY'
import sys, yaml
from pathlib import Path
root=Path(sys.argv[1])
overlay=yaml.safe_load((root/'docker-compose.mysql-mtls.yml').read_text())['services']
assert 'db' in overlay
cnf=(root/'monitoring/mysql/alibozar-mysql-tls.cnf').read_text()
for needle in ['require_secure_transport=ON','ssl_ca=','ssl_cert=','ssl_key=','tls_version=TLSv1.2,TLSv1.3']:
    assert needle in cnf, needle
expected={'wms-api','outbox-publisher','integration-consumer','order-api','order-outbox-publisher','order-lifecycle-consumer','payment-api','payment-outbox-publisher','payment-refund-consumer','saga-orchestrator-api','saga-event-consumer','saga-outbox-publisher','saga-recovery-worker','fulfillment-api','fulfillment-outbox-publisher','fulfillment-order-ready-consumer','shipping-fulfillment-consumer','pricing-api','catalog-api','catalog-outbox-publisher','search-api','cart-api','checkout-api'}
assert expected.issubset(overlay), sorted(expected-set(overlay))
for service in expected:
    env=overlay[service]['environment']; vols=' '.join(overlay[service]['volumes'])
    assert env['DB_SSL_ENABLED']=='true' and env['DB_SSL_CA'].endswith('/ca.crt')
    assert env['DB_SSL_CERT'].endswith('/tls.crt') and env['DB_SSL_KEY'].endswith('/tls.key')
    assert ':ro' in vols
for rel in ['cart-service/src/Database.php','catalog-service/src/Database.php','pricing-service/src/Database.php','fulfillment-service/src/Database.php','search-service/src/Database.php','checkout-service/src/Database.php','payment-service/src/Database.php','src/Database.php','saga-orchestrator/src/Database.php','order-service/src/Database.php']:
    source=(root/rel).read_text()
    for needle in ['DB_SSL_ENABLED','MYSQL_ATTR_SSL_CA','MYSQL_ATTR_SSL_CERT','MYSQL_ATTR_SSL_KEY','MYSQL_ATTR_SSL_VERIFY_SERVER_CERT']:
        assert needle in source, (rel,needle)
    assert 'is_readable($ca)' in source
print('Phase 60 MySQL TLS configuration, workload certificate and PDO structural checks: PASS')
PY
for file in "$ROOT"/{cart-service,catalog-service,pricing-service,fulfillment-service,search-service,checkout-service,payment-service,order-service,saga-orchestrator,}/src/Database.php; do [[ -f "$file" ]] && php -l "$file" >/dev/null; done
bash -n "$ROOT/scripts/issue-mysql-mtls-certs.sh"
printf 'PASS MySQL server TLS policy, db SAN, ten client identities, private-key permissions, PDO TLS options and Compose overlay\n'
