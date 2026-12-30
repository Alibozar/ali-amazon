# Pricing Service — Phase 12

## Responsibility
Pricing is the source of truth for seller/variant prices, price validity windows, price history, promotions, and quote calculation. Catalog owns product content; WMS owns stock; Order must store an immutable price snapshot and revalidate the quote at checkout.

## API
- `POST /v1/prices` — set or update seller price. Required: `product_id`, `seller_id`, `amount`. Optional: `variant_id`, `currency` (default UZS), `compare_at_amount`, `valid_from`, `valid_until`, `changed_by`, `reason`.
- `GET /v1/prices/{product_uuid}?variant_id=...` — active price.
- `GET /v1/quotes?product_id=...&variant_id=...&promo_code=...` — calculates one-unit quote.

## Events
Writes `pricing.price.updated` into transactional outbox. A separate publisher/worker must be connected to RabbitMQ before downstream services receive it.

## Important
No authentication or seller ownership verification is implemented. Never trust caller-provided seller_id in production. Promotion creation/admin APIs and atomic coupon redemption/usage increments are not implemented. Quote currently calculates a single unit and does not reserve promotion usage. Monetary arithmetic in PHP floats is a scaffold; production should use decimal-safe integer minor units or BCMath. Tax, shipping, marketplace commission, and multi-currency FX are outside this phase.
