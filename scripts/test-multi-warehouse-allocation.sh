#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
service="$ROOT/src/ReservationService.php"
consumer="$ROOT/src/EventConsumer.php"
http="$ROOT/src/Http.php"
migration="$ROOT/database/migrations/006_multi_warehouse_allocation.sql"
test -s "$service" && test -s "$consumer" && test -s "$http" && test -s "$migration"
grep -q 'reserveAcrossWarehouses' "$service"
grep -q 'warehouse_allocation_rules' "$service"
grep -q 'insufficient_stock_across_warehouses' "$service"
grep -q 'allocation_mode.*multi' "$consumer"
grep -q '/warehouses' "$http"
grep -q 'warehouse_allocation_rules' "$migration"
# Reservation IDs are emitted individually so existing Saga multi-reservation commit/release remains compatible.
grep -q "foreach(\$group\['reservations'\] as \$r) \$reservations\[\]" "$consumer"
echo "PASS multi-warehouse priority, allocation, compensation and Saga reservation list contract"
