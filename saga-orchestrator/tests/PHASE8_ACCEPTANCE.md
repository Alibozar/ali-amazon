# Phase 8 acceptance checklist

## Static checks
- [ ] PHP syntax check all service files.
- [ ] Composer install and Docker build pass.
- [ ] Create database and apply SQL migrations.

## Integration checks (not run in authoring environment)
- [ ] Duplicate event_id is acknowledged without duplicate saga steps/outbox rows.
- [ ] Order request creates exactly one saga and WMS command.
- [ ] WMS reservation created moves saga to WAITING_PAYMENT.
- [ ] Payment success moves saga to COMMITTING_INVENTORY and emits WMS commit command.
- [ ] WMS committed moves saga to COMPLETED and emits fulfillment-ready event.
- [ ] Payment failure moves saga to COMPENSATING and emits WMS release command.
- [ ] WMS released ends compensation as FAILED.
- [ ] Unknown order/saga result is safely dead-lettered after retry policy is configured.

## Production blockers
- WMS and Payment command adapters and result event contracts must be implemented and tested.
- Current consumer nacks invalid/unprocessable messages without requeue; configure a DLQ and operational replay before production.
- Add event schema versioning, retry/backoff, auth, metrics, tracing, secrets and TLS.
- Add stale-saga timeout/reconciliation worker and manual intervention workflow.
- Define policy for WMS commit failure after payment success, including refund/void compensation.
- Validate all incoming event signatures/producer identity at trust boundary.
