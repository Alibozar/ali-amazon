# Phase 5 acceptance tests

Run in a disposable environment after `docker compose up --build` and migrations 001–004.

1. `GET /health` returns HTTP 200.
2. RabbitMQ management UI shows durable exchange `alibozar.events`.
3. Create reservation; corresponding outbox row is created in the same DB transaction.
4. Publisher emits persistent message and sets `published_at` only after publisher confirmation.
5. Stop RabbitMQ; publisher leaves outbox row unpublished and records an error; it retries on next pass.
6. Restart RabbitMQ; pending event is eventually published.
7. Simulate publisher crash after broker ack but before DB update; duplicate is expected and consumer inbox dedupe must handle it.
8. Invalid integration event is rejected and routed to DLQ.
9. Valid `order.*`, `payment.*`, `fulfillment.*` event is consumed by the sample validator.
10. Confirm no sample consumer business mutation occurs.
11. Verify broker credentials are not production credentials and management UI is not publicly exposed.

Not executed during package generation: Docker build, broker startup, DB migrations, HTTP integration, and end-to-end message delivery.
