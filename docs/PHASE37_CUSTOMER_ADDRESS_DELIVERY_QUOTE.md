# Phase 37 — Customer Address Integration & Delivery Quote Validation

## Implemented
- Customer Service has a private service-to-service address lookup: `GET /internal/customers/{customer_id}/addresses/{address_id}`.
- The lookup requires `X-Internal-Service-Token`, compared with `hash_equals`; the query scopes the address by both customer and address IDs. A caller cannot request another customer's address by ID alone.
- `CUSTOMER_INTERNAL_SERVICE_TOKEN` is a required Compose environment value. It must be a unique random secret of at least 32 characters and must not be committed to source control.
- Shipping delivery creation no longer trusts a caller-provided `fee`. It requires a subtotal and calculates the fee using the active server-side delivery method + region/city rate, weight, and free-shipping threshold.
- Missing/inactive zone or method rates reject creation with `delivery_rate_not_found`; no arbitrary price fallback is used.
- Added static QA contract test and included it in `scripts/qa-run.sh`.

## API contract
Private internal lookup (reachable only over the service network):
`GET /internal/customers/{customer_id}/addresses/{address_id}`
Header: `X-Internal-Service-Token: <secret>`

Shipping delivery create now requires `subtotal` (UZS decimal string). The `fee` field is ignored; the database rate is authoritative. Existing callers must be updated before enabling this behavior.

## Important remaining work
- Fulfillment does not yet call Customer Service and Shipping Service end-to-end; this phase establishes secure address lookup and trusted fee calculation primitives, not an automated customer checkout workflow.
- The service token must be provisioned securely in `.env`/secret manager; do not use a sample or committed secret.
- Shipping quote calculation still uses PHP float arithmetic for the current rate formula. Before production, migrate monetary arithmetic to integer tiyin or a decimal-safe library and add DB integration tests.
- The API Gateway must not expose the `/internal/` route. Network policy/firewall should restrict Customer Service to internal callers.
- Existing Compose deployments must be supplied `CUSTOMER_INTERNAL_SERVICE_TOKEN`; otherwise Customer Service will fail configuration at request time for internal lookups. No live migrations are required for this phase.
- No Docker/MySQL/RabbitMQ runtime E2E, deployment, or production database changes were performed.
