# ALIBOZAR Cumulative Audit — Phases 01–59

## Phase 59 — RabbitMQ east-west mTLS

### Scope and source inspection

The Order, Payment, Saga Orchestrator and Fulfillment service workflows inspected in this archive communicate primarily through RabbitMQ events. The proposed direct HTTP flows (Order → Payment, Saga → WMS/Fulfillment and Payment → Order) are not implemented as direct HTTP client calls in the inspected source. Phase 59 therefore secures the actual transport used by these workflows rather than inventing unimplemented HTTP calls.

### Changes

- Added `AmqpConnection` factories to Order, Payment, Saga Orchestrator and Fulfillment.
- Migrated the inspected publishers and consumers in those four service families to the shared connection factory.
- Added opt-in client TLS configuration with CA, client certificate and private key requirements, peer-chain validation, hostname validation, and TLS port 5671.
- Added `docker-compose.rabbitmq-mtls.yml` overlay for the RabbitMQ broker and 11 API/worker containers in the four service families.
- Added RabbitMQ TLS-only listener configuration requiring TLS 1.3 and a trusted client certificate; plaintext AMQP listener is disabled when the overlay is applied.
- Added an issuance helper for `rabbitmq`, `order-api`, `payment-api`, `saga-orchestrator-api` and `fulfillment-api`; it refuses to overwrite existing identities or initialize a CA.
- Added Phase 59 structural QA and registered it in the cumulative QA runner.

### QA evidence

- Full cumulative QA: **33 PASS, 0 FAIL, 1 SKIP**.
- Go Gateway tests: PASS.
- PHP syntax validation: PASS.
- JavaScript syntax validation: PASS.
- Shell syntax validation: PASS.
- Phase 59 structural RabbitMQ mTLS configuration test: PASS.
- Local PKI issuance for broker and four workloads, broker DNS SAN verification, certificate verification and private-key permission checks: PASS.
- Docker Compose runtime/config validation: SKIP because Docker CLI is unavailable.

### Findings and limitations

1. Live RabbitMQ TLS handshake and fail-closed tests were not run because Docker CLI/broker runtime is unavailable.
2. This phase covers RabbitMQ transport for Order, Payment, Saga Orchestrator and Fulfillment only. Other services' AMQP clients, MySQL, OpenSearch and management UI are not covered.
3. RabbitMQ username/password authentication remains in place in addition to client certificate authentication. Per-certificate broker authorization mapping is not implemented.
4. The overlay is opt-in and must not be enabled until certificates are issued and staging handshake/negative tests pass.
5. Production CA operations, revocation, automated rotation and broker policy hardening remain outstanding.
6. No production deployment or server changes were performed.

# ALIBOZAR Cumulative Audit — Phase 60

## Phase 60 — MySQL TLS transport and PHP PDO client certificate support

### Scope and source inspection

The inspected Compose topology uses one MySQL 8.4 container for multiple schemas. Ten PHP PDO connection factories were present across WMS, Order, Payment, Saga Orchestrator, Fulfillment, Pricing, Catalog, Search, Cart and Checkout. Several Compose services use root/default or shared database credentials. For that reason, this phase enables encrypted transport and client certificate presentation without claiming that per-account `REQUIRE X509` authorization is already enforced.

### Changes

- Added opt-in `docker-compose.mysql-mtls.yml` overlay.
- Added MySQL server TLS policy with `require_secure_transport=ON`, CA, server certificate/private key and TLS 1.2/1.3.
- Added certificate issuance helper for MySQL server identity `db` and ten PHP database workloads.
- Updated ten PHP PDO connection factories to support CA, client certificate and private key configuration. When TLS is enabled, missing/unreadable material or missing pdo_mysql SSL attributes causes a fail-closed exception.
- Added read-only certificate mounts and TLS environment variables for the inspected API and worker containers.
- Added Phase 60 certificate/configuration/syntax test to cumulative QA.

### QA evidence

- Full cumulative QA: **34 PASS, 0 FAIL, 1 SKIP**.
- Phase 60 test: PASS.
- MySQL server certificate DNS SAN `db`: verified.
- Representative client certificate chain and client-auth purpose: verified.
- Private-key permissions: 0600.
- PDO TLS options and Compose overlay structural checks: PASS.
- PHP, Go, JavaScript and shell syntax checks: PASS.
- Docker Compose runtime/config validation: SKIP because Docker CLI is unavailable.

### Findings and limitations

1. The overlay is opt-in and was not enabled against a running database.
2. MySQL is configured to require encrypted transport when the overlay is applied. PDO clients present client certificates, but MySQL accounts are not individually configured with `REQUIRE X509` in this phase.
3. Shared/root credentials and the shared MySQL instance require a dedicated-account and least-privilege migration before mandatory per-service certificate authorization can be safely enforced.
4. A live MySQL TLS handshake, negative client-certificate test and database account policy verification were not performed because Docker/MySQL runtime was unavailable.
5. Production CA operations, revocation and automated certificate rotation remain outstanding.
6. No production deployment or live database changes were performed.
