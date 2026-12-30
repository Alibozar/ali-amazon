# Checkout Service — Phase 14

## Purpose
Checkout validates a buyer's cart and obtains current prices before handing a validated checkout snapshot to Order/Saga. It is not the payment processor and does not own inventory.

## API
- `POST /v1/checkouts` with `Idempotency-Key`, `X-Buyer-ID`, and JSON:
  `{ "cart_id":"UUID", "shipping_address":{"recipient":"...","phone":"...","address":"..."}, "shipping_method":"STANDARD" }`
- `GET /v1/checkouts/{checkout_id}`
- `GET /health`

## Workflow
1. Validate request and idempotency key (payload hash conflict protection).
2. Retrieve cart and verify cart ID matches buyer's active cart.
3. Requote each line from Pricing Service.
4. Store checkout lines and monetary snapshot.
5. Emit `checkout.validated` via transactional outbox for Order/Saga.

## Known gaps
WMS stock availability/reservation is not integrated. Shipping price is currently zero; carrier/rate integration is not implemented. `X-Buyer-ID` is not authentication and must be populated by a trusted API gateway after Identity verification. Cart's current owner headers are also a scaffold. Currency is currently set to UZS and must be derived consistently from price quotes. No outbox publisher/consumer is wired to RabbitMQ in this phase. No live database, Docker, or end-to-end tests have been run.
