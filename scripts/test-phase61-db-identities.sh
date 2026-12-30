#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
bash -n "$ROOT/scripts/provision-db-identities.sh"
python3 - "$ROOT" <<'PY'
import sys, yaml
from pathlib import Path
root=Path(sys.argv[1])
doc=yaml.safe_load((root/'docker-compose.db-identities.yml').read_text())
services=doc['services']
expected={
'wms-api':'WMS','outbox-publisher':'WMS','integration-consumer':'WMS',
'order-api':'ORDER','order-outbox-publisher':'ORDER','order-lifecycle-consumer':'ORDER',
'payment-api':'PAYMENT','payment-outbox-publisher':'PAYMENT','payment-refund-consumer':'PAYMENT',
'saga-orchestrator-api':'SAGA','saga-event-consumer':'SAGA','saga-outbox-publisher':'SAGA','saga-recovery-worker':'SAGA',
'fulfillment-api':'FULFILLMENT','fulfillment-outbox-publisher':'FULFILLMENT','fulfillment-order-ready-consumer':'FULFILLMENT',
'pricing-api':'PRICING','catalog-api':'CATALOG','catalog-outbox-publisher':'CATALOG','cart-api':'CART','checkout-api':'CHECKOUT'}
assert set(expected)==set(services), (set(expected)-set(services),set(services)-set(expected))
for service,prefix in expected.items():
    env=services[service]['environment']
    assert env[f'{prefix}_DB_USER'].startswith('alibozar_')
    assert 'DB_PASSWORD_' in env[f'{prefix}_DB_PASSWORD']
script=(root/'scripts/provision-db-identities.sh').read_text()
for schema in ['wms','order','payment','saga','fulfillment','pricing','catalog','cart','checkout']:
    assert f'alibozar_{schema}' in script
assert 'REQUIRE X509' in script
assert 'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES' in script
assert 'DROP' not in script and 'GRANT ALL' not in script
assert 'at least 32 characters' in script
print('Phase 61: 9 schema-scoped X509 identities, 21 workload overrides, DML-only grants: PASS')
PY
