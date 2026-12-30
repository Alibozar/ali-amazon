# Phase 6 acceptance checklist

## Static checks
- [ ] PHP syntax check all `order-service/src` and `order-service/public` PHP files.
- [ ] Composer dependency install succeeds in a Docker build.
- [ ] Apply `database/000_create_database.sql`, then `database/001_orders.sql`.

## API / database integration checks (not run in the authoring environment)
- [ ] `GET /health` returns service=order.
- [ ] `POST /v1/orders` without Idempotency-Key is rejected.
- [ ] Valid create writes exactly one order, N items, one history row and one outbox row.
- [ ] Repeating the same key returns the existing order and does not duplicate items/events.
- [ ] Same key with different payload is rejected (payload fingerprint comparison is a follow-up hardening item; current behavior returns existing order).
- [ ] Concurrent duplicate requests create one order.
- [ ] Outbox publishes persistent event and records published_at.
- [ ] Broker redelivery is deduplicated by event_id by a future consumer inbox handler.

## Security / production blockers
- Authentication and authorization are not implemented.
- Price and seller/product ownership must be revalidated against trusted Catalog/Pricing services; client-supplied prices are not authoritative.
- Tax, shipping, discounts, commissions, payment capture and refunds are not implemented.
- WMS outcome consumer, reservation compensation and full Saga orchestration are not implemented.
- Add payload fingerprint to idempotency records before production.
- Add rate limiting, request size limits, observability, secrets and TLS before any shared deployment.
