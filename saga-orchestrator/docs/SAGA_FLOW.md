# Phase 8 — Order / WMS / Payment Saga

## Orchestration sequence
1. Order emits `order.inventory_reservation_requested`.
2. Saga creates a durable saga record and emits `wms.reservation.create_requested`.
3. WMS adapter is expected to create the reservation and publish `wms.reservation.created` (or `.rejected` / `.expired`).
4. Saga emits `payment.intent.create_requested`.
5. Payment adapter is expected to create a payment intent and publish `payment.intent.created`; provider outcome arrives as `payment.succeeded` or `payment.failed` / `payment.cancelled`.
6. On payment success, Saga emits `wms.reservation.commit_requested` and `order.payment.succeeded`.
7. On WMS commit confirmation, Saga emits `order.ready_for_fulfillment`.
8. On payment failure, Saga emits `wms.reservation.release_requested` and `order.payment.failed`; release confirmation ends compensation.

## States
`WAITING_INVENTORY`, `WAITING_PAYMENT`, `COMMITTING_INVENTORY`, `COMPENSATING`, `COMPLETED`, `FAILED`.

## Reliability
- Inbox unique event_id prevents duplicate event processing.
- State update and outbox insert share a DB transaction.
- Outbox uses persistent RabbitMQ messages and publisher confirms.
- Delivery is at-least-once. Downstream consumers must also implement inbox deduplication.
- Saga step history is retained for operational diagnosis.

## Integration boundary
This is an orchestration foundation. The WMS and Payment command adapters that consume `*.create_requested`, `*.commit_requested`, and `*.release_requested` are not implemented in this phase. The current WMS and Payment services do not yet publish all result event shapes required here. Therefore end-to-end workflow is not yet operational.
