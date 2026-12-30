# ALIBOZAR event contracts — v1

Exchange: `alibozar.events` (durable topic exchange)

Envelope:
```json
{
  "event_id": "outbox-row-id",
  "event_type": "wms.reservation.created",
  "occurred_at": "2026-12-30T16:00:00+00:00",
  "data": {
    "reservation_id": "123",
    "variant_id": "SKU-VARIANT",
    "warehouse_id": "WH-01",
    "quantity": 2,
    "expires_at": "2026-12-30 16:15:00"
  }
}
```

## WMS events published
- `wms.reservation.created`
- `wms.reservation.released`
- `wms.reservation.expired`
- `wms.reservation.committed`

## Incoming routing keys subscribed by the example consumer
- `order.*`
- `payment.*`
- `fulfillment.*`

The current consumer validates the envelope and logs it only. It deliberately performs no order/payment mutation until a durable consumer inbox/idempotency table and domain-specific handler are implemented.

## Delivery semantics
The outbox publisher uses persistent messages and publisher confirms. A crash after broker confirmation but before `published_at` is stored can cause redelivery. Therefore delivery is **at least once**, not exactly once. Every real consumer must deduplicate by `event_id` in the same database transaction as its business side effect.

## Security
Credentials in compose are local development placeholders. Use Docker secrets or an external secret manager, rotate credentials, restrict management UI/network access, and configure TLS before any shared environment.


## Phase 30 contract validation and DLQ
- Canonical schema: `docs/event-envelope-v1.schema.json`.
- Local fixture check: `./scripts/test-event-contracts.sh`.
- Compatibility note: current services still emit/consume both `data` and `payload` shapes. The validator accepts both during migration; do not treat this as final schema convergence.
- Saga consumer declares durable `saga.orchestrator.dlq` bound to `alibozar.events.dlx`; rejected messages are dead-lettered instead of being silently discarded.
- DLQ replay, bounded retry/backoff and a shared inbox implementation are not yet available.
