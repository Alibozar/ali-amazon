# Phase 26 — Analytics & Business Intelligence

## Delivered
- Dedicated analytics read-model database and API.
- Idempotent event ingestion keyed by `event_id`.
- Admin-only dashboard KPIs: created/paid orders, gross revenue, refunds, net revenue, new customers, product views.
- Daily paid sales series.
- Top sellers and top products based on `order.item_sold`.
- Active/new customer counts.
- Date range validation capped at 366 days.
- API Gateway route and Docker Compose integration.

## API (admin JWT required)
- `POST /api/v1/admin/analytics/events`
- `GET /api/v1/admin/analytics/dashboard?from=YYYY-MM-DD&to=YYYY-MM-DD`
- `GET /api/v1/admin/analytics/sales?from=...&to=...`
- `GET /api/v1/admin/analytics/sellers?from=...&to=...`
- `GET /api/v1/admin/analytics/products?from=...&to=...`
- `GET /api/v1/admin/analytics/customers?from=...&to=...`

## Event types currently accepted
`order.created`, `order.paid`, `order.cancelled`, `order.refunded`, `order.item_sold`, `customer.registered`, `product.viewed`.

Example event:
```json
{
  "event_id": "evt-unique-001",
  "event_type": "order.paid",
  "order_id": "order-uuid",
  "customer_id": 42,
  "amount": "125000.00",
  "currency": "UZS",
  "occurred_at": "2026-12-30 10:15:00"
}
```

## Integration boundaries and limitations
- Order, Payment, Catalog, Seller, Customer, Promotion, Returns and Finance publishers are not yet connected to this analytics ingestion API. Events must currently be posted by an authorized admin/testing integration.
- No RabbitMQ consumer, scheduled snapshot worker, BI visualization frontend, CSV export, or materialized warehouse pipeline is included.
- Revenue aggregation currently sums numeric amounts without grouping by currency. Normalize to a single reporting currency or add currency dimensions before multi-currency production use.
- Seller/product rankings depend on `order.item_sold` events carrying seller_id, product_id, quantity and amount.
- Refund totals depend on `order.refunded` events.
- The analytics ingestion failures table is reserved for future consumer-side error capture; no automated failure writer exists yet.
- No Docker/MySQL runtime integration test or deployment was performed.
