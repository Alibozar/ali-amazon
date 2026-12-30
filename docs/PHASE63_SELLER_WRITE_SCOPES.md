# Phase 63 — Seller JWT write-scope minimization

## Finding
The Seller JWT previously included write permissions for Finance, Returns, Shipping, and Promotions. The inspected service routes showed that the sensitive finance administration, return administration/refund, and promotion administration actions are admin-gated. Seller role did not need those broad Gateway write scopes.

## Change
Removed the Seller role's write scopes for:
- `/api/v1/finance`
- `/api/v1/returns`
- `/api/v1/shipping`
- `/api/v1/promotions`

Retained the explicit `/api/v1/products:write` permission for seller product creation, with Catalog's approved-seller resolution. Read permissions remain where already defined.

## Verification
Run:

```bash
bash scripts/test-phase63-seller-write-scopes.sh
```

The test is static source inspection only. Existing access tokens retain their old claims until expiry; users must obtain a newly issued token for the narrowed permissions to take effect. No production token revocation or deployment was performed.
