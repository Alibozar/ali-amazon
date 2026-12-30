# ALIBOZAR — Phase 19: Customer Management & CRM Service

## Delivered
- Separate PHP 8.3 service `customer-api` on port 8098 with its own MySQL schema.
- Customer profile read/update with language and marketing-consent fields.
- Customer delivery-address list/create/delete; default-address handling on create.
- Wishlist list/add/delete.
- Customer support ticket create/list.
- Admin support queue and ticket status/priority updates.
- HS256 JWT signature, issuer, audience and expiry verification inside the service.
- API Gateway routes and buyer/seller permission grants.
- Docker Compose service and MySQL initialization mount.

## API
- `GET/PATCH /api/v1/customers/me`
- `GET/POST /api/v1/customers/me/addresses`
- `DELETE /api/v1/customers/me/addresses/{id}`
- `GET/POST /api/v1/customers/me/wishlist`
- `DELETE /api/v1/customers/me/wishlist/{id}`
- `GET/POST /api/v1/support/tickets`
- `GET /api/v1/admin/customers/support?status=open`
- `PATCH /api/v1/admin/customers/support/{id}`

## Validation
See the Phase 19 validation report included in this archive.

## Not implemented
No Order/Saga event integration or purchase history feed, no automated RFM/behavior segmentation,
no CRM analytics dashboard, campaign engine, notifications, support replies/attachments, address
geocoding, or product catalog existence validation. `customer_activity` is schema groundwork only.
This is a development baseline, not production-certified.
