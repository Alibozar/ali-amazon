# Phase 47 — Database Migration Management & Schema Versioning

## What was added
- `database/migrations/manifest.json`: explicit ordered inventory of the 21 existing incremental migrations.
- `scripts/migrate.php`: per-service migration planner, status checker and controlled applier.
- Per-database `schema_migrations` ledger with SHA-256 checksums and `started/applied/failed` states.
- MySQL advisory lock per service to prevent concurrent migration runners.
- Checksum drift and previously failed migrations stop execution rather than silently retrying.

## Commands
Run from the repository root. Set the service-specific environment variables before connecting:
`WMS_DB_HOST`, `WMS_DB_NAME`, `WMS_DB_USER`, `WMS_DB_PASSWORD`; similarly use `CATALOG_`, `CHECKOUT_`, `FULFILLMENT_`, `ORDER_`, `PAYMENT_`, `SAGA_`, and `SHIPPING_` prefixes.

```bash
php scripts/migrate.php plan
php scripts/migrate.php status
php scripts/migrate.php plan fulfillment
php scripts/migrate.php status fulfillment
php scripts/migrate.php apply fulfillment
```

`apply` changes a database. It is deliberately not run as part of this delivery. Review the plan, take a verified backup, confirm credentials and schema state, then run one service at a time during a maintenance window.

## Important safety boundaries
- MySQL DDL commonly performs implicit commits. The runner does not claim transactional rollback.
- There are no down migrations in the current source archive; automated rollback is not provided.
- A migration marked `failed` is blocked. Inspect the schema and repair manually; do not delete the ledger row blindly.
- Existing base schema files (`001_*.sql`, `000_create_database.sql`) are not automatically applied by this incremental migration runner.
- Migration names are scoped by service database, so identical version labels in different services are valid.
- SQL parsing supports the current repository's ordinary DDL statements and strips leading `USE db;` statements. Stored procedures, delimiter directives and trigger bodies are not supported.
- The manager does not prove that historical migrations were previously applied. First run `status` against each existing database and reconcile it with actual schema before applying pending migrations.

## Source inventory finding
The archive contained 21 incremental SQL migration files. Some are in service-specific `database/migrations/` folders, while older WMS migrations are split between `database/` and `database/migrations/`. This manifest records those paths explicitly. It does not infer that the migrations are safe to apply to every existing database.
