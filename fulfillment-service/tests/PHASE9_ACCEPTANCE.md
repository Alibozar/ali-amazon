# Phase 9 acceptance checklist

## Static checks
- [ ] PHP syntax check all service files.
- [ ] Composer install and Docker build pass.
- [ ] Apply both SQL scripts.

## Integration tests (not run in authoring environment)
- [ ] Create fulfillment requires idempotency key and valid destination/items.
- [ ] Duplicate order creation returns existing fulfillment.
- [ ] Invalid status transitions are rejected.
- [ ] Status changes and tracking events are transactionally recorded.
- [ ] Tracking number uniqueness is enforced.
- [ ] Outbox events publish to RabbitMQ with persistent delivery.
- [ ] Saga `order.ready_for_fulfillment` starts fulfillment once.
- [ ] `fulfillment.delivered` updates Order lifecycle exactly once.

## Production blockers
- Current service trusts request body; must fetch order/shipping/item facts from Order service.
- The current idempotency key is validated but not persisted; uniqueness is currently by order_id.
- Add signed carrier webhooks, replay protection and provider event inbox.
- Add proof-of-delivery, failed-delivery retry, returns/RMA and COD reconciliation.
- Add picking/packing task allocation, barcode scanning, package-level item allocation.
- Add auth, role-based access, audit, rate limits, tracing, secrets and TLS.
