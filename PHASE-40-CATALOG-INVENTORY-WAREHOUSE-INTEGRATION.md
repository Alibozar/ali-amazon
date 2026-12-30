# Phase 40 — Catalog–Inventory–Warehouse Integration

## Delivered
- Catalog variants now support an optional `warehouse_id` field and migration `catalog-service/database/migrations/003_variant_warehouse.sql`.
- Internal Catalog lookup returns only ACTIVE product + active variant data, including seller, product title, SKU, weight and configured warehouse. Protected by `CATALOG_INTERNAL_SERVICE_TOKEN`.
- WMS exposes a read-only internal inventory availability endpoint protected by `WMS_INTERNAL_SERVICE_TOKEN`. It returns total, reserved and available quantity.
- Checkout resolves each cart line against Catalog, rejects product/seller mismatches, requires authoritative weight and warehouse, checks WMS availability, and uses Catalog snapshots rather than client-supplied names/SKU/warehouse/weight.
- Checkout continues to obtain price from Pricing; stock check is preflight only and does not reserve stock. Saga/WMS reservation remains the authoritative race-safe reservation step.

## Required configuration
Set `CATALOG_INTERNAL_SERVICE_TOKEN` and `WMS_INTERNAL_SERVICE_TOKEN` to independent random secrets of at least 32 characters. Configure `warehouse_id` on active variants and ensure WMS inventory uses the same variant ID and warehouse ID.

## Migration
Apply `catalog-service/database/migrations/003_variant_warehouse.sql` once to an existing database. The compose init mount only applies on a fresh MySQL volume; do not assume it migrates an existing volume.

## Limitations
- No warehouse assignment policy or multi-warehouse optimization; one configured warehouse per variant.
- Preflight stock availability is subject to race conditions. Actual WMS reservation during Saga remains mandatory.
- No runtime MySQL/RabbitMQ/Docker E2E test was performed in this environment. No deployment or live database mutation was performed.
