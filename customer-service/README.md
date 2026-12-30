# Customer Management & CRM Service — Phase 19

Owns customer profile, delivery addresses, wishlist, customer support tickets and basic activity schema.
Uses the Identity-issued HS256 JWT; `sub` is the customer user ID. Customer data is isolated by that ID.
The admin support queue is restricted to role `admin`.

## Routes (via API Gateway)
- GET/PATCH `/api/v1/customers/me`
- GET/POST `/api/v1/customers/me/addresses`; DELETE `/api/v1/customers/me/addresses/{id}`
- GET/POST `/api/v1/customers/me/wishlist`; DELETE `/api/v1/customers/me/wishlist/{id}`
- GET/POST `/api/v1/support/tickets`
- GET `/api/v1/admin/customers/support?status=open`
- PATCH `/api/v1/admin/customers/support/{id}`
- GET `/health` (direct service health)

## Known boundaries
Purchase history, automated customer segmentation, campaign management, CRM dashboards, customer merge,
product existence checks, address geocoding, support replies/attachments and notification delivery are not
implemented. `customer_activity` is schema groundwork only. Profile/address/wishlist/ticket APIs are
not connected to Order/Saga event streams. Marketing consent is stored but no campaign system uses it.
