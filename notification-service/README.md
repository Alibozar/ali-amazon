# Notification Service — Phase 20

Owns notification requests and per-user channel preferences. Channels: email, SMS, Telegram and in-app.
API validates the Identity HS256 JWT and scopes customer records by token `sub`.

## Routes
- POST `/api/v1/notifications` — enqueue notification (supports `Idempotency-Key`)
- GET `/api/v1/notifications` — caller's notification history
- GET/PATCH `/api/v1/notifications/preferences` — channel and marketing preferences
- GET `/api/v1/admin/notifications?status=queued` — admin queue inspection
- GET `/health` — direct service health

## Delivery adapter status
The included worker is deliberately `log_only`: it redacts recipient output and changes queued items
to `simulated`. It does NOT deliver messages to real email, SMS or Telegram providers. Provider
credentials, consent/compliance workflows, templates/localization, delivery receipts, retries/DLQ,
webhooks, unsubscribe links and in-app client UI must be integrated before production use.
The API is a development baseline, not a production notification platform.
