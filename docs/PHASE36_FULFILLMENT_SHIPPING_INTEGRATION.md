# Phase 36 — Fulfillment & Shipping Integration

## Implemented
- Added a durable RabbitMQ consumer for `order.ready_for_fulfillment` in Fulfillment Service.
- Consumer validates the event envelope, deduplicates by `event_id` through `fulfillment_inbox`, and records a unique pending request by `order_id`.
- Because Phase 35 Order snapshots do not contain recipient name, phone, delivery address, delivery method, or a trusted shipping quote, the consumer does **not** fabricate those fields or create an invalid shipment. It records `AWAITING_DELIVERY_DETAILS` and emits `fulfillment.details_required` through the Fulfillment transactional outbox.
- Added `GET /v1/fulfillments/pending` to inspect requests awaiting details. Existing `POST /v1/fulfillments` can create fulfillment once the required delivery details and item snapshot are supplied; creation updates the pending request and emits `fulfillment.created` with the provided shipping handoff snapshot.
- Added a Shipping Service consumer for `fulfillment.created`. It uses a durable inbox for deduplication and records the event as `AWAITING_DELIVERY_DETAILS` in its integration table. It does not create a `delivery_jobs` row because Phase 9/25 event data does not include a verified customer identity and server-calculated fee/quote.
- Added durable queues and DLQs, Compose workers, migration files, and static QA contract.

## Required migrations
Apply after the base schemas and the Phase 31 outbox reliability migrations:
1. `fulfillment-service/database/migrations/003_order_ready_inbox.sql`
2. `shipping-service/database/migrations/002_fulfillment_event_inbox.sql`

The fulfillment outbox publisher also requires the previously documented Phase 31 reliability migration to be applied to `fulfillment_outbox` before it runs. The root MySQL init directory only runs on a brand-new data volume; existing volumes require explicit, backed-up migration execution.

## Not implemented / production blockers
- No Customer Service address lookup or verified recipient snapshot is connected to Order/Checkout.
- No authenticated customer flow to submit fulfillment details; the internal Fulfillment API is not a public customer-facing endpoint and must remain protected behind an authorized gateway/BFF before production.
- Shipping quote calculation and fee verification are not connected to fulfillment creation. No delivery job is created automatically.
- No Shipping status-to-Fulfillment/Order feedback consumer yet.
- No live RabbitMQ/MySQL/Docker end-to-end tests. No deployment or database migration was executed.
