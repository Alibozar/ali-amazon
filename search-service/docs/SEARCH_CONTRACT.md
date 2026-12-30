# Search Service — Phase 11

## Boundary
Search owns query execution, index mappings, and search-event deduplication. Catalog remains the product source of truth. Pricing, inventory, seller authorization, and checkout eligibility remain outside this service.

## API
`GET /v1/search?q=...&category_id=...&brand_id=...&seller_id=...&sort=newest&page=1&per_page=20`

Only ACTIVE documents are returned. `per_page` is capped at 100. Empty `q` lists active indexed documents. Search fields: title, SKU, description, and attributes.

## Events
Consumes `catalog.product.created`, `catalog.product.updated`, `catalog.product.published`, and `catalog.product.archived`. Envelope: `{ "event_id":"UUID", "event_type":"catalog.product.updated", "payload": { "product_id":"...", "status":"ACTIVE", "title":"..." } }`.

The event publisher must include a complete trusted search projection in payload. Inbox deduplicates event IDs. Failed processing is recorded for operations; this scaffold has no DLQ or replay endpoint.

## Operations / security
OpenSearch is configured for local development with its security plugin disabled. Do not expose it publicly. Production requires TLS, authentication, snapshots, replica strategy, resource limits, and network policy. Search API currently has no authentication or rate limiting.
