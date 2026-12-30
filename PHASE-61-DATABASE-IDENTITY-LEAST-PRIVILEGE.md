# Phase 61 — Database Identity & Least-Privilege Runtime Access

## Scope

This phase replaces the shared MySQL `root` runtime identity for the nine database domains already covered by the Phase 60 PDO mTLS implementation: WMS, Order, Payment, Saga, Fulfillment, Pricing, Catalog, Cart and Checkout.

## Delivered

- `docker-compose.db-identities.yml` is an opt-in Compose overlay for 21 API/worker workloads. Workloads belonging to one bounded service domain share that domain's runtime account; domains do not share accounts.
- `scripts/provision-db-identities.sh` provisions nine accounts with independent passwords, `REQUIRE X509`, and schema-scoped `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `CREATE TEMPORARY TABLES` grants.
- Passwords must be supplied by the operator as independent values of at least 32 characters. No real credentials are stored in the repository.
- `.env.example` documents variable names and safe placeholders only.
- Runtime accounts receive no global privileges and no DDL privileges such as `CREATE`, `ALTER`, `DROP`, or `INDEX`.
- Provisioning is an explicit operator action; the QA suite never changes a database.

## Activation sequence

1. Create independent secrets for `DB_PASSWORD_WMS`, `DB_PASSWORD_ORDER`, `DB_PASSWORD_PAYMENT`, `DB_PASSWORD_SAGA`, `DB_PASSWORD_FULFILLMENT`, `DB_PASSWORD_PRICING`, `DB_PASSWORD_CATALOG`, `DB_PASSWORD_CART`, and `DB_PASSWORD_CHECKOUT` in an untracked `.env` or secrets manager.
2. Ensure the Phase 60 PKI has issued client certificates for all workloads in the identity overlay and the MySQL server certificate is valid for DNS name `db`.
3. Start or access the intended staging database and verify the Phase 60 TLS server configuration.
4. Run `scripts/provision-db-identities.sh` explicitly against that Compose project.
5. Start the stack with both `docker-compose.mysql-mtls.yml` and `docker-compose.db-identities.yml` overlays, then run real connection and negative authorization tests.

## Important limitations

- This phase does not execute provisioning against a live database and does not change any existing DB accounts.
- The DB identity overlay is opt-in and must be used together with the Phase 60 MySQL mTLS overlay; otherwise `REQUIRE X509` accounts will reject connections.
- The nine service domains covered here are the domains with the Phase 60 `Database.php` PDO TLS integration. Other PHP services that currently instantiate PDO directly (Identity, Seller, Notification, Media, Customer, Shipping, Returns, Review, Promotion, Seller Finance and Analytics) remain outside this phase and require their own TLS-aware DB connector and least-privilege migration.
- Runtime DML grants are deliberately separate from schema migration. A dedicated, short-lived migration identity and controlled DDL workflow remain future work.
- Workloads within the same domain (for example API and outbox worker) share a domain account in this phase. Per-workload accounts and finer table-level privileges are future hardening.
- No real MySQL mTLS handshake, grant enforcement, or Docker runtime test was possible in this environment because Docker CLI is unavailable.

## Acceptance evidence

- Static test verifies nine schema-scoped identities and 21 Compose workload overrides.
- Provisioning script syntax is checked.
- No `GRANT ALL` or destructive DDL grants are issued by the runtime provisioning script.
