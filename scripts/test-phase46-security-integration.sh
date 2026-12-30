#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php -l "$ROOT/fulfillment-service/src/WarehouseStaffService.php" >/dev/null
php -l "$ROOT/fulfillment-service/src/WarehouseOpsService.php" >/dev/null
php -l "$ROOT/fulfillment-service/src/Http.php" >/dev/null
(cd "$ROOT/api-gateway" && go test ./...)
grep -q 'warehouse_permission_required' "$ROOT/api-gateway/internal/gateway/gateway.go"
grep -q 'picking_task_assigned_to_another_worker' "$ROOT/fulfillment-service/src/WarehouseOpsService.php"
grep -q 'SELECT \* FROM fulfillment_warehouse_staff WHERE id=? FOR UPDATE' "$ROOT/fulfillment-service/src/WarehouseStaffService.php"
python3 -c 'import sys,yaml; assert "8089" in yaml.safe_load(open(sys.argv[1]))["services"]["fulfillment-api"].get("expose",[])' "$ROOT/docker-compose.yml"
if grep -q 'ports: \["8089:8089"\]' "$ROOT/docker-compose.yml"; then echo 'Fulfillment host port is still published' >&2; exit 1; fi
echo 'Phase 46 security and integration checks: PASS'
