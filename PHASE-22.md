# ALIBOZAR — Phase 22: Review & Rating Service

## Scope delivered
- Separate Review Service and database (`alibozar_review`).
- Customer review submission with 1–5 rating, title/body validation.
- One review per user per product (database unique constraint).
- New reviews enter `pending`; only approved reviews are public.
- Admin moderation: approve, reject, hide; each transition is written to an audit table.
- Helpful vote, one vote per user per review.
- Product rating summary (approved review count and average).
- Seller rating aggregate endpoint (approved reviews only).
- JWT verification inside the service and API Gateway routing/permissions.

## API
- `POST /api/v1/reviews` — submit `{product_id, rating, title?, body, seller_id?}`.
- `GET /api/v1/reviews/mine` — current user's reviews.
- `GET /api/v1/product-reviews/products/{product_id}/reviews?page=1` — approved public reviews and summary.
- `POST /api/v1/reviews/{review_uuid}/helpful` — helpful vote.
- `GET /api/v1/seller-ratings/sellers/{seller_id}/rating` — seller aggregate.
- `GET /api/v1/admin/reviews?status=pending|approved|rejected|hidden|all` — admin moderation queue.
- `PATCH /api/v1/admin/reviews/{review_uuid}/moderation` — `{status, reason?}`.

## Important integrity limitations
- `verified_purchase` is always `false` in this phase. The system does not award a verified-purchase badge from a client-supplied flag. Trusted Order/Saga event verification is not connected yet.
- `seller_id` is optional and currently supplied by the review request; it is NOT cross-validated against Catalog's `catalog_products.seller_id`. Seller rating aggregates are therefore preliminary and must not be presented as authoritative until this mapping is resolved through a trusted internal Catalog lookup/event.
- Product existence is not yet checked against Catalog.
- Reviews are one-per-user-per-product; editing, reply threads, images/video, abuse reports, automated spam detection, and moderation notifications are not implemented.
- Helpful voting does not yet prevent a review author from voting on their own review.
- No live MySQL/Docker integration test was run; only static/syntax and packaging checks below.

## Deployment
Not deployed. No server, domain, hosting, or production resources were changed.
