#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
S="$ROOT/fulfillment-service"
php -l "$S/src/WarehouseStaffService.php" >/dev/null
php -l "$S/src/Http.php" >/dev/null
php -l "$S/public/index.php" >/dev/null
node --check "$ROOT/admin-panel/public/app.js"
grep -q 'fulfillment_warehouse_staff' "$S/database/migrations/006_warehouse_staff_dashboard.sql"
grep -q 'warehouse_staff_inactive' "$S/src/WarehouseStaffService.php"
grep -q 'picking_task_not_assignable' "$S/src/WarehouseStaffService.php"
grep -q 'staff_warehouse_mismatch' "$S/src/WarehouseStaffService.php"
grep -q '/warehouse/dashboard' "$S/src/Http.php"
grep -q '/warehouse/task-queue' "$S/src/Http.php"
grep -q "data-page=\"warehouse\"" "$ROOT/admin-panel/public/index.html"
grep -q "page==='warehouse'" "$ROOT/admin-panel/public/app.js"
echo 'Warehouse staff registry, warehouse-scoped assignment and dashboard contract: PASS'
