# Order service — Phase 6

## Scope delivered
- Separate Order Management service folder and independent `alibozar_order` schema.
- Create order and read order API.
- Request idempotency key required for creation.
- Order item snapshots preserve the submitted product name, SKU, seller, warehouse, variant, quantity and price.
- Atomic database transaction writes order, items, status history and an outbox event.
- Outbox publisher emits `order.inventory_reservation_requested` to the shared `alibozar.events` topic exchange.

## Initial lifecycle
`PENDING_INVENTORY` → `INVENTORY_RESERVED` → `PENDING_PAYMENT` → `PAID` → `FULFILLING` → `COMPLETED`

Failure/cancellation states to implement with guarded transitions in the next iteration:
`INVENTORY_REJECTED`, `PAYMENT_FAILED`, `CANCELLED`, `REFUND_PENDING`, `REFUNDED`.

## API
`POST /v1/orders` — requires `Idempotency-Key`.
`GET /v1/orders/{uuid}`.
`GET /health`.

The create payload accepts customer_id, currency, and items. Each item carries product_id, variant_id, seller_id, warehouse_id, product_name, quantity, unit_price, optional sku.

## Important boundary
This phase emits a reservation request only. It does not yet call WMS synchronously, consume WMS outcomes, create payment intents, or implement a complete Saga. The order stays `PENDING_INVENTORY` until a later integration worker processes WMS events.
