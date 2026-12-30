#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
python3 - "$ROOT" <<'PY'
import re, sys
from pathlib import Path
root=Path(sys.argv[1])
identity=(root/'identity-service/src/Identity.php').read_text()
gateway=(root/'api-gateway/internal/gateway/gateway.go').read_text()
catalog=(root/'catalog-service/src/Http.php').read_text()
# Seller receives only an explicit product-write permission, not a wildcard.
m=re.search(r"'seller'\s*=>\s*\[(.*?)\],\s*default\s*=>", identity, re.S)
assert m, 'seller permission map not found'
seller=m.group(1)
assert "'/api/v1/products:write'" in seller
assert "'*'" not in seller
assert 'p == prefix+":"+need' in gateway
assert 'p == prefix+":*"' in gateway
assert "in_array($role, ['seller', 'admin'], true)" in catalog
assert 'approvedSellerForUser' in catalog
assert 'approvedSellerById' in catalog
assert "body['seller_id']" in catalog or "$body['seller_id']" in catalog
# Buyer/default role must not inherit product write.
m=re.search(r"default\s*=>\s*\[(.*?)\]\s*\};", identity, re.S)
assert m, 'default permission map not found'
assert "'/api/v1/products:write'" not in m.group(1)
print('Phase 62: seller product-write permission, Gateway enforcement, approved seller resolution: PASS')
print('Review note: seller finance/returns/shipping/promotions write scopes require service-level authorization audit.')
PY
