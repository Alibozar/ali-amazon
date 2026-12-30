# Catalog Service — domain boundaries

Catalog is the source of truth for category/brand/product/variant metadata and image object keys.

- Pricing and promotions belong to Pricing Service; no price columns are stored here.
- Available/reserved stock belongs to WMS; no stock quantity is stored here.
- Binary image upload and CDN delivery are not implemented. `storage_key` is a reference to a future object-storage integration.
- `seller_id` is required but is not authenticated or checked against Seller/Identity Service in this foundation. Never expose this API publicly before adding service authentication and seller ownership authorization.
- Product status is currently changed by an internal-style endpoint. Production requires role-based moderation policy and an audited transition matrix.
- Category and brand administration are SQL-seeded in this phase; dedicated admin APIs/UI are future work.

## Events

Topic exchange: `alibozar.events`

- `catalog.product.created`
- `catalog.product.updated`
- `catalog.product.published`
- `catalog.product.archived`

Outbox rows are committed with the product transaction. Publisher uses persistent RabbitMQ messages and publisher confirms. Consumers must deduplicate by `event_id`/AMQP `message_id`.

## Initial data example

```sql
INSERT INTO catalog_categories(name,slug) VALUES ('Elektronika','elektronika');
INSERT INTO catalog_brands(name,slug) VALUES ('ALIBOZAR','alibozar');
```
