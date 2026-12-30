# Cart Service — Phase 13

## Responsibility
Cart stores a temporary buyer selection. Catalog remains authoritative for product content, Pricing for prices/promotions, WMS for stock, and Order for final order records.

## API
- `GET /v1/cart` — retrieve active cart.
- `POST /v1/cart/items` — add `{product_id,seller_id,variant_id?,quantity}`.
- `PATCH /v1/cart/items/{item_id}` — update `{quantity}`.
- `DELETE /v1/cart/items/{item_id}` — remove line.
- `GET /v1/cart/quote` — obtain indicative price total from Pricing Service.

## Ownership
For this scaffold, owner is identified by `X-Cart-Owner-Type: USER|GUEST` and `X-Cart-Owner-Id`. If absent, a random HttpOnly guest cookie is issued. These headers are NOT authentication. Production must derive USER owner from verified Identity token, and must prevent clients from impersonating another owner.

## Important boundaries
Cart does not reserve inventory, guarantee price, create orders, or store payment data. Quote is indicative only. Checkout must revalidate price, promotion, product availability, and stock, then create an Order with immutable snapshots. Cart-to-user merge, abandoned-cart jobs, item validation against Catalog/Seller, event publisher, rate limits, and authentication are not implemented.
