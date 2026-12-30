# Phase 38 — Checkout Address Resolution & Server-Side Shipping Quote

## Delivered
- Checkout now requires `customer_address_id` instead of trusting a free-form shipping address from the checkout request.
- Checkout resolves the address through Customer Service's internal endpoint, using `CUSTOMER_INTERNAL_SERVICE_TOKEN`; Customer Service scopes the lookup by buyer ID and address ID.
- Checkout forwards the buyer's Bearer JWT to Shipping Service and requests a quote for the validated address region/city, basket subtotal, and calculated item weight.
- Checkout requires the requested `shipping_method` to be present in the returned active server-side quote list. It no longer hardcodes shipping amount to zero.
- The selected quote and address ID are persisted in checkout session and copied into `checkout.validated` outbox payload.
- Added schema migration `checkout-service/database/002_shipping_quote_snapshot.sql`, Compose wiring and static contract QA.

## Request contract
`POST /v1/checkouts` now expects `cart_id`, `customer_address_id`, and `shipping_method`. The caller must also provide `X-Buyer-ID`, `Idempotency-Key`, and `Authorization: Bearer ...` (normally supplied by the authenticated gateway path).

## Important limitations
- Item weight is summed from cart `weight_kg`; missing item weights currently count as zero. Catalog/cart must eventually guarantee authoritative weight data.
- Checkout's monetary calculations still use PHP float and should be migrated to integer minor units or a decimal library before production.
- Checkout still does not reserve inventory or itself create the Order/Saga; the outbox event is the handoff.
- Shipping quote and checkout persistence are cross-service operations, not a distributed transaction. A rate change after quote does not mutate the stored snapshot.
- Apply migration 002 to existing databases manually through the controlled migration process. MySQL init scripts only run on a fresh data volume.
- Static and syntax checks do not replace live MySQL/RabbitMQ/API end-to-end tests. No deployment or live DB changes were performed.
