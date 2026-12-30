# PHASE 31 — Reliable Messaging & Outbox Retry Management

## Scope
Outbox reliability improvements were implemented for Order, Payment, Saga, Fulfillment and Catalog publishers.

## Publisher behavior
- Pending rows are selected with `FOR UPDATE SKIP LOCKED` in a short DB transaction.
- A 90-second `locked_until` lease prevents parallel publisher workers from claiming the same row.
- Messages are published as persistent RabbitMQ messages with publisher confirms.
- Success sets `published_at`, clears retry metadata and increments `attempts`.
- Failure stores a truncated `last_error`, clears the lease, increments `attempts`, and schedules exponential retry.
- Retry delay: 5 seconds × 2^attempt, capped at 3600 seconds.
- After 8 failed attempts, row is marked `dead_lettered_at` and excluded from automatic publishing.
- Publisher batch size is clamped to 1–500.

## Database migration
Each service has a one-time migration:
`<service>/database/migrations/002_outbox_reliability.sql`

Apply the migration to each service database before starting its updated publisher. Do not apply these ALTER statements repeatedly. Existing rows remain eligible because new fields are nullable.

## Important delivery semantics
This remains **at-least-once**. A broker confirm can be received and the process can crash before `published_at` commits; a later worker may publish the event again. Consumers must use durable inbox deduplication by `event_id` in the same transaction as the domain side effect.

## Dead-letter state
This phase implements a database-level terminal outbox state (`dead_lettered_at`) after 8 failed attempts. It is not the same as RabbitMQ DLQ. A controlled replay/admin tool is not included yet. Operators should inspect `last_error` and manually clear `dead_lettered_at`, reset attempts and set `next_attempt_at=UTC_TIMESTAMP(6)` only after diagnosing the cause.

## Tests
- `scripts/test-outbox-reliability.sh` checks all five publisher implementations and migrations.
- `scripts/qa-run.sh` includes this check alongside existing Gateway, syntax and event-contract tests.

## Known limitations
- Docker, MySQL and RabbitMQ runtime tests were not possible in this environment.
- Publisher confirms and `wait_for_pending_acks_returns` are retained; broker behavior under connection loss needs runtime testing.
- A worker crash leaves a row leased for up to 90 seconds before another worker can claim it.
- No automated DLQ replay UI/CLI, metrics, alerting or distributed tracing is included.
- Consumer inbox dedupe is not yet standardized across all services.
- Migrations must be applied before updated publishers run; the phase does not run migrations automatically.
