#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
python3 - "$ROOT" <<'PY'
import sys, yaml
from pathlib import Path
r=Path(sys.argv[1])
compose=yaml.safe_load((r/'docker-compose.mtls-frontends.yml').read_text())['services']
checkout=compose['checkout-api']
env=checkout.get('environment',{})
expected={
 'ALIBOZAR_MTLS_ENABLED':'true',
 'MTLS_CA_FILE':'/run/alibozar-mtls/ca.crt',
 'MTLS_CLIENT_CERT':'/run/alibozar-mtls/checkout-api/tls.crt',
 'MTLS_CLIENT_KEY':'/run/alibozar-mtls/checkout-api/tls.key',
 'CATALOG_SERVICE_URL':'https://catalog-mtls:8443',
 'PRICING_SERVICE_URL':'https://pricing-mtls:8443',
 'CART_SERVICE_URL':'https://cart-mtls:8443',
 'CUSTOMER_SERVICE_URL':'https://customer-mtls:8443',
 'WMS_SERVICE_URL':'https://wms-mtls:8443',
 'ORDER_SERVICE_URL':'https://order-mtls:8443',
}
for k,v in expected.items():
 if str(env.get(k,'')) != v: raise SystemExit(f'checkout overlay missing {k}={v}')
vol='\n'.join(checkout.get('volumes',[]))
for part in ('checkout-api:/run/alibozar-mtls/checkout-api:ro','ca.crt:/run/alibozar-mtls/ca.crt:ro'):
 if part not in vol: raise SystemExit('missing readonly mTLS mount: '+part)
for name in ('catalog','pricing','customer','wms','order','cart'):
 conf=(r/f'mtls-frontends/conf.d/{name}-mtls.conf').read_text()
 if 'ssl_verify_client on;' not in conf or 'CN=(api-gateway|checkout-api)' not in conf:
  raise SystemExit(f'{name}: checkout client identity not allowed by mandatory mTLS frontend')
client=(r/'checkout-service/src/HttpClient.php').read_text()
for token in ("'verify_peer'=>true", "'verify_peer_name'=>true", "'allow_self_signed'=>false", "'local_cert'=>$cert", "'local_pk'=>$key", "mtls_requires_https_upstream", "mtls_client_material_unavailable"):
 if token not in client: raise SystemExit('PHP mTLS client missing '+token)
print('PASS Checkout -> Catalog, Pricing, Customer, WMS and Order mTLS configuration')
PY
php -l "$ROOT/checkout-service/src/HttpClient.php" >/dev/null
printf 'PASS PHP mTLS client syntax\n'
