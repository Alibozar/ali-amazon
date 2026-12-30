#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
need(){ grep -Fq "$2" "$1" || { echo "Missing contract: $2 in $1"; exit 1; }; }
need "$ROOT/catalog-service/database/migrations/004_variant_multi_warehouse.sql" "CREATE TABLE catalog_variant_warehouses"
need "$ROOT/catalog-service/src/CatalogService.php" "warehouse_candidates"
need "$ROOT/checkout-service/src/CheckoutRepository.php" "insufficient_available_inventory_across_catalog_warehouses"
need "$ROOT/checkout-service/src/CheckoutRepository.php" "allocation_mode'=>'multi'"
need "$ROOT/order-service/src/OrderService.php" "warehouse_candidates"
need "$ROOT/order-service/src/OrderService.php" "allocation_mode"
need "$ROOT/src/EventConsumer.php" "valid_warehouse_candidates_required"
need "$ROOT/src/ReservationService.php" "allowedWarehouseIds"
need "$ROOT/order-service/database/migrations/005_multi_warehouse_routing.sql" "ADD COLUMN warehouse_candidates"
need "$ROOT/checkout-service/database/migrations/004_multi_warehouse_routing.sql" "ADD COLUMN warehouse_candidates"
echo "Catalog multi-warehouse routing contract PASS"
