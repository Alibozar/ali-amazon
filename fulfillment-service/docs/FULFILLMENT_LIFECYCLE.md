# Phase 9 — Fulfillment Service

## Scope
- Independent fulfillment database and service.
- Create a fulfillment record from an order's shipping snapshot and items.
- Track pick/pack/dispatch/delivery status transitions.
- Store packages and shipment tracking events.
- Add carrier and tracking number.
- Publish fulfillment lifecycle events using transactional outbox.

## Status flow
`PENDING_PICKING` → `PICKING` → `PICKED` → `PACKING` → `PACKED` → `READY_FOR_HANDOVER` → `SHIPPED` → `IN_TRANSIT` → `DELIVERED`

Alternative paths include `DELIVERY_FAILED`, `RETURNING`, `RETURNED`, and cancellation before shipment.

## API
- `POST /v1/fulfillments` (requires Idempotency-Key)
- `GET /v1/fulfillments/orders/{order_uuid}`
- `POST /v1/fulfillments/orders/{order_uuid}/status`
- `POST /v1/fulfillments/orders/{order_uuid}/tracking`
- `GET /health`

## Integration boundary
This service is not yet subscribed to `order.ready_for_fulfillment`; current creation is an API operation. Warehouse picking tasks, carrier APIs, live GPS, delivery proof, COD settlement, returns inspection and refunds are not implemented. Authentication and authorization are also not implemented.
