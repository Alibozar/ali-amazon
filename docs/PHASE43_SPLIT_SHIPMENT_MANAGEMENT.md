# Phase 43 — Multi-Warehouse Split Shipment Management

## Scope

- Fulfillment supports a split plan containing 1–50 warehouse shipments.
- Every fulfillment item must be allocated in full across shipments; over-allocation, under-allocation, duplicate warehouse entries, and unknown item references are rejected.
- A SHA-256 canonical allocation fingerprint makes retries idempotent and rejects a different plan after the first successful plan.
- Each warehouse shipment has its own shipment UUID/number and item quantities.
- `fulfillment.shipment.created` is written to the Fulfillment transactional outbox.
- Shipping consumes split-shipment events with inbox deduplication. It creates one delivery job per shipment only when customer identity, recipient, address, item weights, order total, and a matching active delivery rate are available. Otherwise it records an explicit pending integration status.

## API

`POST /api/v1/fulfillments/orders/{order_id}/split-shipments`

```json
{
  "shipments": [
    {"warehouse_id":"WH-TAS-01","items":[{"order_item_ref":"line-1","quantity":2}]},
    {"warehouse_id":"WH-SAM-01","items":[{"order_item_ref":"line-2","quantity":1}]}
  ]
}
```

`GET /api/v1/fulfillments/orders/{order_id}/shipments`

## Required migrations

Apply after the base Fulfillment and Shipping schemas and the Phase 36 inbox migrations:

- `fulfillment-service/database/migrations/004_split_shipments.sql`
- `shipping-service/database/migrations/003_split_shipment_jobs.sql`

These files are intentionally not auto-applied to an existing database. Back up the databases and review migration effects before applying.

## Operational limitations

- The current `order.ready_for_fulfillment` event carries only `order_id`; the existing consumer still creates an explicit pending request. A trusted internal operator/service must create the Fulfillment record with recipient/address/order snapshot before a split plan can be created.
- Warehouse allocation quantities must come from the authoritative WMS reservation result. The API validates complete allocation coverage but does not independently prove that a warehouse holds the reserved stock.
- Shipment-level picking/packing transitions, per-shipment courier status feedback to Order, and customer-facing unified tracking are not yet implemented.
- Shipping job creation is conditional on complete weight/address/rate data; missing data remains pending instead of being guessed.
- No Docker/MySQL/RabbitMQ runtime E2E test or deployment was performed in this phase.
