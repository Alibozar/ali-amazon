# Phase 62 — Seller permission and Catalog authorization regression

## Scope
Static regression coverage for the Seller JWT permission needed to create Catalog products and the downstream approved-seller identity lookup.

## Verified controls
- Identity issues Seller an explicit `/api/v1/products:write` permission.
- Seller does not receive the global `*` permission.
- API Gateway checks the required route/method permission.
- Catalog accepts Seller/Admin roles for product creation and resolves the seller identity through Seller Service.
- Seller lookup must use approved seller records; Admin-provided seller IDs are also validated.

## Review item
The Seller permission map also contains write scopes for finance, returns, shipping, and promotions. This phase does not assume those scopes are safe: each target service still requires an independent ownership/role audit before production readiness.

## Verification
Run:

```bash
bash scripts/test-phase62-seller-permissions.sh
```

This is a source-level regression test. It does not replace PHP runtime, Go unit, Docker, database, or HTTP integration tests.
