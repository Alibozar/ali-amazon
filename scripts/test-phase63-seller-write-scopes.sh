#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
python3 - "$ROOT" <<'PY'
import re, sys
from pathlib import Path
root=Path(sys.argv[1])
identity=(root/'identity-service/src/Identity.php').read_text()
finance=(root/'seller-finance-service/public/index.php').read_text()
returns=(root/'returns-service/public/index.php').read_text()
shipping=(root/'shipping-service/src/ShippingService.php').read_text()
promotion=(root/'promotion-service/public/index.php').read_text()
m=re.search(r"'seller'\s*=>\s*\[(.*?)\],\s*default\s*=>",identity,re.S)
assert m, 'seller permission map not found'
seller=m.group(1)
assert "'/api/v1/products:write'" in seller, 'seller product write permission missing'
for scope in ['/api/v1/finance:write','/api/v1/returns:write','/api/v1/shipping:write','/api/v1/promotions:write']:
    assert scope not in seller, f'unnecessary seller write permission remains: {scope}'
assert "if(($c['role']??'')!=='admin')throw new RuntimeException('forbidden',403);" in finance
assert "if(!$admin)throw new RuntimeException('forbidden');" in returns
assert "if(!$admin)throw new RuntimeException('forbidden');" in promotion
assert "private function admin(array $c):void{if(($c['role']??'')!=='admin')" in shipping
print('Phase 63: Seller JWT write scopes narrowed; privileged service routes remain admin-gated: PASS')
PY
