# Phase 59 — RabbitMQ east-west mTLS for Order, Payment, Saga and Fulfillment

## Architecture finding

The inspected Order, Payment, Saga Orchestrator and Fulfillment flows are primarily event-driven through RabbitMQ. The proposed direct HTTP paths (Order → Payment, Saga → WMS/Fulfillment, Payment → Order) are not implemented as direct HTTP clients in the current source. This phase therefore secures the actual transport used by these workflows instead of inventing HTTP calls.

## Implemented

- Added a shared `AmqpConnection` factory to Order, Payment, Saga Orchestrator and Fulfillment services.
- All inspected publisher/consumer connection sites in these four services now use the factory.
- TLS is opt-in per service using `<PREFIX>_RABBITMQ_TLS_ENABLED=true`.
- In TLS mode, clients require a readable CA, client certificate and private key, verify the broker chain and hostname, reject self-signed peers, and use port 5671 by default.
- Added an opt-in Compose overlay `docker-compose.rabbitmq-mtls.yml` covering API, outbox publisher and consumer workloads.
- Added RabbitMQ TLS-only listener configuration: TLS 1.3, peer verification and mandatory client certificates; plaintext AMQP listener is disabled when the overlay is applied.
- Added certificate issuance helper for broker identity `rabbitmq` and workload identities `order-api`, `payment-api`, `saga-orchestrator-api`, `fulfillment-api`. It refuses to overwrite existing identities and never initializes/overwrites a CA.
- Added structural QA coverage.

## Enablement sequence (staging only)

1. Initialize/use the protected local or staging CA.
2. Issue identities with `scripts/issue-rabbitmq-mtls-certs.sh` (the script refuses existing identity directories).
3. Validate certificate SAN for `rabbitmq` and clientAuth EKU before rollout.
4. Start with `docker compose -f docker-compose.yml -f docker-compose.rabbitmq-mtls.yml config` and then a staging broker handshake test.
5. Only after all workers have certificates, apply the overlay; it disables the plaintext AMQP listener.

## Validation and limits

- PHP syntax and structural configuration tests are included in cumulative QA.
- Docker runtime and live RabbitMQ mTLS handshake were not run because Docker CLI/broker runtime is unavailable in this environment.
- This phase covers RabbitMQ transport for the four named service families. It does not secure MySQL, OpenSearch, management UI, or all other services' RabbitMQ connections.
- RabbitMQ user/password authentication remains in place in addition to client certificates; broker-side per-certificate authorization mapping is not implemented here.
- Do not enable the overlay in production until certificate issuance, backup, rotation, revocation, broker policy and staging fail-closed tests are completed.
- No deployment was performed.
