# Phase 7 acceptance checklist

## Static
- [ ] PHP syntax passes for all service files.
- [ ] Composer dependency installation and Docker build pass.
- [ ] Apply the two SQL scripts.

## Integration tests (not executed in authoring environment)
- [ ] Health endpoint responds.
- [ ] Intent create requires Idempotency-Key and validates amount/currency.
- [ ] Duplicate key returns existing intent without duplicate outbox event.
- [ ] Provider success/failure/cancel results are persisted transactionally.
- [ ] Duplicate provider webhook event is rejected by inbox unique key (webhook handler remains to implement).
- [ ] Outbox publisher delivers persistent events to RabbitMQ.
- [ ] Order service consumes payment result and transitions order state exactly once using inbox deduplication.

## Production blockers
- No gateway adapter or signed webhook route.
- No refund or partial refund workflow.
- No real provider reconciliation, settlement, chargeback or dispute handling.
- No authentication/authorization, rate limiting, TLS, secrets manager or observability.
- Idempotency key currently does not compare payload fingerprints.
- Order ID/customer/amount must be validated against trusted Order service before intent creation.
