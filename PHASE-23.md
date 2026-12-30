# ALIBOZAR — Phase 23: Promotion & Marketing Service

## Scope delivered
- Separate PHP Promotion Service on port 8102 and database `alibozar_promotion`.
- Campaign lifecycle: draft, active, paused, ended.
- Coupon creation with unique code, fixed UZS or percentage discount (basis points), optional cap, minimum basket, total usage limit and per-customer limit.
- Authenticated coupon validation and estimated discount calculation using integer UZS arithmetic.
- Admin redemption recording with per-coupon usage accounting and unique coupon/order protection.
- Campaign and coupon administration listings.
- JWT validation in the service, Gateway route integration and buyer permissions for campaign discovery/coupon validation.

## API via Gateway
- `GET /api/v1/promotions/campaigns` — active campaigns.
- `POST /api/v1/promotions/coupons/validate` — `{code, subtotal_uzs}`; returns an estimate.
- `GET /api/v1/admin/promotions/campaigns` — admin list.
- `POST /api/v1/admin/promotions/campaigns` — `{name, description?, starts_at, ends_at}` using `YYYY-MM-DD HH:MM:SS`.
- `PATCH /api/v1/admin/promotions/campaigns/{uuid}/status` — `{status: active|paused|ended}`.
- `GET /api/v1/admin/promotions/coupons` — admin list.
- `POST /api/v1/admin/promotions/coupons` — `{campaign_id, code, discount_type: fixed|percent, fixed_amount_uzs? , percent_bps?, max_discount_uzs?, min_order_uzs?, usage_limit?, per_user_limit?}`.
- `POST /api/v1/admin/promotions/redemptions` — admin recording `{code, customer_user_id, order_id, subtotal_uzs}` after manually verifying the order/customer.

## Discount rules
- Percentage uses basis points: `100` = 1%, `1000` = 10%, `10000` = 100%.
- Fixed discounts and calculated discounts are capped at the basket subtotal.
- All monetary values are integer UZS; no floating-point arithmetic is used.

## Important limitations
- Checkout/Pricing does not yet call this service. Coupon validation uses the submitted subtotal and is an estimate, not an authoritative checkout price. Integrate with Pricing/Checkout and recompute server-side before production order confirmation.
- Admin redemption is intentionally admin-only because there is no trusted Order lookup/event integration yet. The admin must independently verify order and customer; the service cannot verify them at present.
- Campaign targeting by category/seller/product, stacking/exclusion rules, automatic promotions, banners, campaign analytics, customer segmentation, marketing consent workflows, and provider delivery are not implemented.
- No automatic notification is sent when a campaign starts.
- No Docker/MySQL end-to-end test was run.

## Deployment
Not deployed. No server, domain, hosting, or production resources were changed.
