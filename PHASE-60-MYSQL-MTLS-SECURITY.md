# Phase 60 — MySQL TLS transport and PHP PDO client certificate support

## Scope

The inspected Compose topology uses one MySQL 8.4 container for multiple schemas. Several PHP `Database.php` classes connect with a mix of service accounts and `root` defaults. This phase therefore enables TLS transport and client-certificate presentation without prematurely applying `REQUIRE X509` to shared/root accounts.

## Changes

- Added opt-in `docker-compose.mysql-mtls.yml` overlay.
- Added MySQL TLS configuration with `require_secure_transport=ON`, CA, server certificate/private key and TLS 1.2/1.3.
- Added a certificate issuance helper for the MySQL server identity (`db`) and ten PHP DB workloads.
- Updated ten PHP PDO connection factories to support CA validation, client certificate and private key; missing TLS material fails closed when TLS is enabled.
- Added read-only certificate mounts and TLS environment variables for the inspected API and worker containers.
- Added Phase 60 structural, certificate and syntax tests to cumulative QA.

## QA evidence

- Phase 60 test: PASS.
- MySQL server certificate DNS SAN `db`: verified.
- Ten client certificates: chain and client-auth purpose verified.
- Private key permissions: 0600.
- PDO TLS configuration and Compose overlay structure: PASS.
- Docker Compose runtime validation remains skipped when Docker CLI is unavailable.

## Limitations / required next work

1. This is an opt-in configuration. Do not enable until the CA and certificates have been provisioned in a protected environment.
2. The MySQL server is configured to require encrypted transport. PDO clients present client certificates, but MySQL user accounts are not yet individually set to `REQUIRE X509`.
3. The current shared/root database credentials and shared MySQL instance require a dedicated-account and least-privilege migration before mandatory per-service certificate authorization can be safely enforced.
4. A live MySQL TLS handshake, negative client-certificate test and database account policy verification require Docker/staging runtime and were not performed here.
5. No deployment or live database changes were made.
