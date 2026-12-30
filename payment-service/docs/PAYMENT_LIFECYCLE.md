# Payment Service — Phase 7

## Scope
- Independent `alibozar_payment` database and Payment microservice.
- Create and retrieve payment intents.
- Idempotency key on intent creation.
- Payment transaction ledger records provider-facing transaction outcomes.
- Provider-result method can record `succeeded`, `failed`, or `cancelled`.
- Transactional outbox emits `payment.intent.created`, `payment.succeeded`, `payment.failed`, or `payment.cancelled`.

## State model
`CREATED` → `SUCCEEDED | FAILED | CANCELLED`
Refund states and partial refund support are not yet implemented.

## API
- `POST /v1/payment-intents` (requires `Idempotency-Key`)
- `GET /v1/payment-intents/{uuid}`
- `GET /health`

## Important safety boundary
No real payment gateway adapter is connected. No card numbers, CVV, bank credentials, or raw payment credentials are accepted or stored. The `recordProviderResult` method is an internal integration seam, not a public endpoint. A real provider webhook must verify signatures, timestamps, replay protection, amount/currency/order binding and persist an inbox record before changing payment state.
