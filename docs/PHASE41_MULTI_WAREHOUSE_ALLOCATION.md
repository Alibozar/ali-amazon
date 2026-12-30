# Phase 41 — Multi-Warehouse Allocation & Inventory Reservation Optimization

## Delivered
- WMS internal inventory endpoint `GET /internal/v1/inventory/{variant_id}/warehouses`, protected by `WMS_INTERNAL_SERVICE_TOKEN`, returns per-warehouse total/reserved/available quantities.
- Added `warehouse_allocation_rules` migration. Enabled rules can set warehouse priority; unconfigured warehouses use priority 1000. An explicitly preferred warehouse is considered first, then configured priority, then available quantity descending, then warehouse ID.
- Added `ReservationService::reserveAcrossWarehouses()` with FIFO/FEFO batch allocation delegated to the existing per-warehouse atomic reservation implementation.
- WMS command consumer accepts `allocation_mode: "multi"` and can create multiple reservations for one variant line. It emits each reservation ID in the existing result event, compatible with Saga multi-reservation commit/release.
- On an insufficient aggregate quantity or later allocation error, the method attempts to release reservations already created in that allocation group.

## Command contract
A WMS `wms.reservation.create_requested` item may use:

```json
{"variant_id":"VARIANT-1","quantity":7,"allocation_mode":"multi","allocation_strategy":"FEFO","warehouse_id":"WH-PREFERRED"}
```

`warehouse_id` is optional in multi mode and, if supplied, is a preference rather than a hard constraint. Single mode retains its required warehouse ID.

## Important consistency boundary
Each warehouse reservation is committed in its own database transaction. The group operation is therefore a compensating workflow, not one atomic cross-warehouse transaction. If the process crashes between reservations and before command-result persistence, the existing event retry/idempotency path must reconcile the partially created reservations. Compensation failures require operational reconciliation. Existing Saga state must persist every returned reservation ID.

## Required migration/configuration
Apply `database/migrations/006_multi_warehouse_allocation.sql` once after the base WMS schema. Populate `warehouse_allocation_rules` with warehouse IDs and priorities as needed. No migration was applied to a live database in this phase.

## Not included / limitations
- Catalog and Checkout still model a single configured warehouse per variant; upstream `allocation_mode: multi` must be enabled by a subsequent integration phase.
- No inter-warehouse transfer workflow, split-shipment customer choice, carrier cost optimization, or geographical distance scoring.
- FIFO/FEFO batch selection is applied independently within each selected warehouse.
- Runtime MySQL/RabbitMQ/Docker E2E tests were not run. No deployment or live database mutation was performed.
