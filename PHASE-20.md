# ALIBOZAR — Phase 20: Notification Service

## Delivered
- Separate PHP 8.3 notification API on port 8099 and own MySQL schema.
- Notification request queue for email, SMS, Telegram and in-app channels.
- Per-user channel preferences and marketing-consent flag.
- Idempotency-Key support for notification submission.
- User notification history and admin queue inspection.
- Worker with safe log-only adapter; recipients are redacted in logs.
- HS256 JWT verification, API Gateway routes, Identity permissions and Compose integration.

## API
- `POST /api/v1/notifications`
- `GET /api/v1/notifications`
- `GET/PATCH /api/v1/notifications/preferences`
- `GET /api/v1/admin/notifications?status=queued`

## Delivery status
The worker marks queued messages `simulated`. No real message is sent. Email/SMS/Telegram
provider adapters, delivery receipts, retries/DLQ, webhooks, localized templates, unsubscribe
and compliance workflows are not implemented. Do not treat `simulated` as delivered.

## Validation
See `PHASE-20-VALIDATION.md`. Docker runtime / real provider integration tests were not run.
No production deployment was performed.
