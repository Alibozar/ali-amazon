# Phase 25 — Shipping & Logistics Service

## Scope
Separate shipping service with delivery methods, region/city zones, configurable rate rows, quote calculation, courier records, delivery jobs, tracking numbers, status history and customer/admin APIs.

## API (through API Gateway)
- `GET /api/v1/shipping/methods`
- `POST /api/v1/shipping/quotes` — region, city, weight_kg, subtotal
- `POST /api/v1/shipping/deliveries` — creates a delivery job using a fulfillment UUID and order UUID
- `GET /api/v1/shipping/deliveries/mine`
- `GET /api/v1/shipping/tracking/{tracking_number}`
- `GET /api/v1/admin/shipping/deliveries`
- `POST /api/v1/admin/shipping/couriers`
- `POST /api/v1/admin/shipping/deliveries/{uuid}/assign`
- `POST /api/v1/shipping/deliveries/{uuid}/status`

## Important boundaries
- Shipping owns its delivery job and tracking history. Fulfillment remains the source for warehouse picking/packing and fulfillment package state.
- Delivery creation is currently an authenticated API call; no RabbitMQ event consumer or automatic Fulfillment integration is wired.
- Customer address data is supplied in the create request; the service does not query Customer Service to validate saved addresses.
- Courier user mapping is metadata only; courier login/role provisioning is not included.
- Delivery fee quote is a configured rate calculation; no geocoding, distance matrix, carrier API, live GPS, proof-of-delivery, cash-on-delivery, or payment capture.
- The `fee` supplied on delivery creation is not recalculated against the quote endpoint; production must make this trusted server-side.
- No runtime Docker/MySQL end-to-end test or deployment was performed.
