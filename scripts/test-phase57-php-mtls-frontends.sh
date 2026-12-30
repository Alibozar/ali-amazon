#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
python3 - "$ROOT" <<'PYCODE'
import sys,yaml
from pathlib import Path
root=Path(sys.argv[1]); base=yaml.safe_load((root/'docker-compose.yml').read_text())['services']; front=yaml.safe_load((root/'docker-compose.mtls-frontends.yml').read_text())['services']
expected=[n for n in base if n.endswith('-api')]
for svc in expected:
 alias=svc[:-4]+'-mtls'
 if alias not in front: raise SystemExit(f'missing frontend {alias}')
 if base[svc].get('ports'): raise SystemExit(f'plaintext host port still published: {svc}')
 if not base[svc].get('expose'): raise SystemExit(f'private backend port not exposed: {svc}')
for alias,spec in front.items():
 if alias == 'checkout-api':
  continue  # application workload identity mount, not an Nginx frontend
 conf=(root/'mtls-frontends/conf.d'/f'{alias}.conf').read_text()
 for token in ('ssl_verify_client on;','ssl_protocols TLSv1.3;','ssl_client_certificate','api-gateway','proxy_pass $backend;','set $backend http://'):
  if token not in conf: raise SystemExit(f'{alias}: missing {token}')
 if spec.get('ports'): raise SystemExit(f'{alias}: must not publish host port')
print(f'PASS {len(expected)} PHP API services have private backends and mandatory-client-cert TLS frontend definitions')
PYCODE
(cd "$ROOT/api-gateway" && go test ./...)
printf 'PASS phase57 mTLS frontend structural and Gateway routing tests\n'
