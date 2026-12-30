#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
grep -q "getVariantForCheckout" "$root/catalog-service/src/CatalogService.php"
grep -q "variant_warehouse_not_configured" "$root/catalog-service/src/CatalogService.php"
grep -q "CATALOG_INTERNAL_SERVICE_TOKEN" "$root/catalog-service/src/Http.php"
grep -q "quantity_available" "$root/src/Http.php"
grep -q "WMS_INTERNAL_SERVICE_TOKEN" "$root/src/Http.php"
grep -q "insufficient_available_inventory" "$root/checkout-service/src/CheckoutRepository.php"
grep -q "catalog_variant_weight_required" "$root/checkout-service/src/CheckoutRepository.php"
grep -q "003_variant_warehouse.sql" "$root/PHASE-40-CATALOG-INVENTORY-WAREHOUSE-INTEGRATION.md"
echo "Catalog–Inventory–Warehouse contract: PASS"
