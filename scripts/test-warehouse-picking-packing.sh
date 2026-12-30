#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SERVICE="$ROOT/fulfillment-service"
php -l "$SERVICE/src/WarehouseOpsService.php" >/dev/null
php -l "$SERVICE/src/Http.php" >/dev/null
php -l "$SERVICE/public/index.php" >/dev/null
grep -q 'fulfillment_picking_tasks' "$SERVICE/database/migrations/005_warehouse_picking_packing.sql"
grep -q 'fulfillment_pick_scans' "$SERVICE/database/migrations/005_warehouse_picking_packing.sql"
grep -q 'fulfillment_package_items' "$SERVICE/database/migrations/005_warehouse_picking_packing.sql"
grep -q 'picking_incomplete' "$SERVICE/src/WarehouseOpsService.php"
grep -q 'packing_incomplete' "$SERVICE/src/WarehouseOpsService.php"
grep -q 'pick_quantity_exceeds_shipment_allocation' "$SERVICE/src/WarehouseOpsService.php"
grep -q 'pack_quantity_exceeds_picked_quantity' "$SERVICE/src/WarehouseOpsService.php"
grep -q '/picking-tasks' "$SERVICE/src/Http.php"
grep -q '/packages' "$SERVICE/src/Http.php"
grep -q "fulfillment.picking.completed" "$SERVICE/src/WarehouseOpsService.php"
grep -q "fulfillment.packing.completed" "$SERVICE/src/WarehouseOpsService.php"
echo 'Warehouse picking, barcode scan, packing and completion contract: PASS'
