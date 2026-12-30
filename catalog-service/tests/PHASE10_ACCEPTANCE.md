# Phase 10 acceptance checklist

- [x] Separate Catalog database schema for categories, brands, products, variants, images, inbox and outbox.
- [x] Product create/get/list/status API foundation.
- [x] Seller-scoped idempotency key with payload fingerprint conflict detection.
- [x] SKU uniqueness and product/category/brand foreign keys.
- [x] Product lifecycle events persisted in transactional outbox.
- [x] RabbitMQ outbox publisher with persistent messages and confirms.
- [x] Docker Compose service definitions and health endpoint.
- [ ] MySQL migration execution and integration tests.
- [ ] Identity/Seller authentication and seller ownership authorization.
- [ ] Category/brand admin APIs, object storage upload, search indexing consumer.
- [ ] Moderation workflow and production security review.

Static PHP syntax and Composer JSON validation are run during packaging. Docker/MySQL/RabbitMQ runtime tests are not claimed unless executed separately.
