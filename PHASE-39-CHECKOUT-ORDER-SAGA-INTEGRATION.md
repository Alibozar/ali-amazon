# Phase 39 — Checkout → Order → Saga Handoff

## Delivered
- Added authenticated checkout confirmation endpoint `POST /v1/checkouts/{id}/confirm`.
- Checkout ownership is checked against the authenticated buyer ID forwarded by API Gateway.
- API Gateway now rewrites checkout paths to the Checkout Service and injects `X-Buyer-ID` from verified JWT claims.
- Checkout calls the internal Order endpoint with a deterministic idempotency key `checkout:<checkout_uuid>` and a shared internal service token.
- Order Service accepts only the internal service token for the checkout handoff endpoint.
- Order records persist checkout ID and shipping amount; order total is recalculated from authoritative line prices plus shipping amount and compared with the checkout total.
- Order inventory-reservation event amount now includes shipping, while subtotal and shipping amount are also retained in event data for reconciliation.
- Checkout persists the shipping address snapshot and retains product/warehouse snapshot fields if supplied.
- Added migration `order-service/database/migrations/004_checkout_totals.sql` and checkout migration `checkout-service/database/003_order_handoff.sql`.
- Added static QA contract test.

## Safety behavior / known blockers
- Current Cart Service schema does not provide authoritative `warehouse_id` or product-name snapshots. Checkout confirmation therefore fails closed with `authoritative_warehouse_and_product_snapshot_required` rather than inventing a warehouse or product name. Catalog/Inventory ownership and stock-routing metadata must be integrated in the next phase.
- Order creation is idempotent using checkout UUID, but cross-service recovery after Order commit and before Checkout update relies on retrying the same deterministic idempotency key.
- This phase does not yet guarantee automatic Checkout outbox → Order delivery; the authenticated confirmation endpoint is the explicit handoff.
- Payment gateway is not configured; no money movement is claimed. WMS and Saga are only triggered through the existing Order outbox pipeline.
- Apply Checkout migration 003 and Order migration 004 manually through controlled migration operations on existing databases.
- Static tests do not replace live MySQL/RabbitMQ/API end-to-end tests. No migration, deployment, or live database mutation was performed.
