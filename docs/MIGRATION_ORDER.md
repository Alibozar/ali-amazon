# ALIBOZAR database migration order (cumulative archive)

This repository is a cumulative development scaffold. It does not yet have one universal migration runner. Apply each service's SQL files to its own database, in ascending numeric order, after the corresponding `database/001_*.sql` base schema. Never run a migration twice. Back up the database and test on a disposable copy first.

| Service | Ordered migrations |
|---|---|
| WMS (root `database/migrations`) | `005_command_inbox_results.sql`, then `006_multi_warehouse_allocation.sql` (after WMS base and reservation outbox migration 004) |
| Order | `002_outbox_reliability.sql`, `004_checkout_totals.sql`, `005_multi_warehouse_routing.sql` |
| Payment | `002_outbox_reliability.sql` |
| Saga | `002_outbox_reliability.sql`, `003_multi_reservation_ids.sql` |
| Fulfillment | `002_outbox_reliability.sql`, `003_order_ready_inbox.sql`, `004_split_shipments.sql`, `005_warehouse_picking_packing.sql`, `006_warehouse_staff_dashboard.sql` |
| Catalog | `002_outbox_reliability.sql`, `003_variant_warehouse.sql`, `004_variant_multi_warehouse.sql` |
| Checkout | `004_multi_warehouse_routing.sql` |
| Shipping | `002_fulfillment_event_inbox.sql`, `003_split_shipment_jobs.sql` |

**Important:** this table is an operator checklist, not an executable migration engine. Confirm each SQL file against the actual current schema before applying it. The archive contains historical phase changes; do not blindly apply old files to a database already migrated to a later state. Existing Docker named volumes do not rerun `/docker-entrypoint-initdb.d` scripts.
