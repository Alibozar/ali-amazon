# Phase 46 — Production Security & Integration Testing Foundation

## Scope delivered

1. Gateway warehouse endpoints now require explicit warehouse-scoped read/write permissions. Generic fulfillment write permission is not sufficient. Admin role remains allowed.
2. Fulfillment task assignment now locks the staff row during assignment, preventing a concurrent staff status change from racing with the assignment transaction.
3. Picking start, barcode scan and completion verify that the supplied worker ID matches the task's assigned staff ID when the task is assigned. Completion now requires `worker_id` in its request body.
4. Fulfillment API is no longer published on host port `8089`; it is exposed only to services on the Docker network. The API Gateway can still reach it by service DNS.
5. Added Gateway unit coverage for warehouse permission separation and a Phase 46 test script.

## Permission contract

- Admin role: allowed.
- Read-only warehouse access: `fulfillment:warehouse:read` or `warehouse:read`.
- Warehouse mutation: `fulfillment:warehouse:write` or `warehouse:write`.
- `fulfillment:warehouse:*` and `*` grant both.
- A generic `/api/v1/fulfillments:write` permission does not grant warehouse workforce administration.

## API change

`POST /api/v1/fulfillments/picking-tasks/{id}/complete` now requires:

```json
{"worker_id":"<assigned warehouse staff ID>"}
```

## Verification performed

Run `scripts/test-phase46-security-integration.sh` for PHP syntax checks, Go Gateway unit tests and security configuration assertions.

## Remaining production blockers

- Worker identity is still supplied as a staff ID in the request body; this phase does not bind staff IDs to a cryptographically verified staff JWT. The Gateway permission gate is a perimeter control, not a complete per-worker identity solution.
- Docker/MySQL/RabbitMQ runtime integration and browser E2E were not executed in this environment.
- Secrets and database credentials in the base compose file remain development placeholders and must be externalized/rotated before deployment.
- Migrations must be applied deliberately to existing database volumes; this phase does not run migrations or touch live data.
- No production deployment was performed.
