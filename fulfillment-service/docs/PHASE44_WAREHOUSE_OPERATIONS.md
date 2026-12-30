# Phase 44 — Warehouse Picking, Packing & Barcode Operations

## Workflow

1. Create one picking task for a split shipment.
2. Start the task with a worker identifier.
3. Scan each item barcode (variant ID is accepted only as a compatibility fallback when the barcode snapshot is null).
4. The service checks that scanned quantity does not exceed that shipment's allocation.
5. Picking completion is rejected until every shipment line is fully picked.
6. Create one or more packages for the shipment, scan packed quantities, and complete packing.
7. Packing completion seals the shipment's open packages and changes shipment status to `PACKED`.

Picked and packed quantities are stored per `fulfillment_shipment_items` row, not globally per fulfillment item. This matters when the same order line is split across multiple warehouses.

## API

- `POST /v1/fulfillments/shipments/{shipment_id}/picking-tasks` — optional `assigned_to`.
- `POST /v1/fulfillments/picking-tasks/{task_id}/start` — `worker_id`.
- `POST /v1/fulfillments/picking-tasks/{task_id}/scan` — `barcode`, `quantity`, `worker_id`.
- `POST /v1/fulfillments/picking-tasks/{task_id}/complete`.
- `POST /v1/fulfillments/shipments/{shipment_id}/packages` — optional package dimensions.
- `POST /v1/fulfillments/packages/{package_id}/scan` — `barcode`, `quantity`, `worker_id`.
- `POST /v1/fulfillments/shipments/{shipment_id}/packing/complete`.

The API Gateway maps `/api/v1/fulfillments/...` to the Fulfillment service's `/v1/fulfillments/...` routes.

## Migration

Apply `fulfillment-service/database/migrations/005_warehouse_picking_packing.sql` after migrations `003_order_ready_inbox.sql` and `004_split_shipments.sql` (and the existing base schema). The migration is not applied automatically.

## Limitations

- Barcode values are metadata snapshots from the Order/Fulfillment input. Catalog barcode validation and barcode uniqueness enforcement are not yet integrated.
- Worker identity is accepted as an API field; production must derive it from a verified staff JWT and enforce warehouse membership/role.
- No handheld scanner UI, label printing, carrier handover, or live database/RabbitMQ E2E tests are included.
- Events are written to the Fulfillment Outbox; publishing depends on the existing outbox worker and reliability migration.
