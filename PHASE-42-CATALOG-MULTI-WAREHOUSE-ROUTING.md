# Phase 42 — Catalog Multi-Warehouse & Intelligent Fulfillment Routing

## Delivered
- Added `catalog_variant_warehouses` mapping with per-variant warehouse, priority, region, city and active flag.
- Legacy `catalog_variants.warehouse_id` is backfilled into the mapping table by migration 004 and remains a fallback for older records.
- Catalog internal variant lookup returns all active warehouse candidates.
- Checkout intersects Catalog candidates with WMS balances, prefers destination region/city matches, then priority and available quantity, and checks aggregate availability.
- Checkout snapshots the eligible warehouse ID allowlist and sets `allocation_mode=multi`.
- Order persists and forwards the candidate allowlist and allocation mode to Saga/WMS.
- WMS multi-warehouse reservation is constrained to the candidate allowlist, preserving its existing atomic-per-warehouse reserve and compensation behavior.

## Migrations
Apply after prior migrations:
1. Catalog: `catalog-service/database/migrations/004_variant_multi_warehouse.sql` after 003.
2. Checkout: `checkout-service/database/migrations/005_multi_warehouse_routing.sql` after 003.
3. Order: `order-service/database/migrations/005_multi_warehouse_routing.sql` after `004_checkout_totals.sql` (both migrations must be applied; order is not a numeric sequence dependency).

For a fresh DB, the root Compose file mounts Catalog and Checkout migration 004. Order DB is separately initialized according to `order-service` README; apply its migration manually as documented.

## Routing rules
- Destination city match outranks region match; region match outranks no match.
- Then lower Catalog priority value wins; then higher available stock; then stable warehouse ID.
- WMS reserves from allowed candidates only, with preferred warehouse first and its configured allocation priority as fallback.
- Checkout checks aggregate availability but does not reserve stock; the Saga/WMS reservation is authoritative and may still reject if stock changes concurrently.

## Limitations
- Routing uses manually maintained Catalog region/city metadata, not geocoding or live carrier ETAs.
- A single order line may split across multiple warehouses; downstream fulfillment/shipping split-package orchestration is not yet fully implemented.
- Per-warehouse reservations are separate transactions with compensation, not one distributed atomic transaction.
- Existing MySQL volumes do not automatically run newly mounted init scripts; apply migrations explicitly to existing databases.
- No deployment or live database mutation was performed.
