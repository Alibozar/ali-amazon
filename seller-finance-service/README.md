# ALIBOZAR Seller Finance & Commission Service — Phase 18

## What is included
- Commission policies: global, category-specific, and seller-specific overrides.
- Default development policy: 10% commission. This is a technical placeholder, not a legal or commercial recommendation.
- Sale posting with unique `(order_id, seller_user_id)` protection.
- Double-entry-style seller ledger: gross sale credit, commission debit, payout debit.
- Seller balance, ledger history, payout request and payout status.
- Admin payout approval/rejection/settlement and aggregate report.
- UZS currency in this phase.

## API through API Gateway

Seller:
- `GET /api/v1/finance/me`
- `GET /api/v1/finance/ledger?page=1&limit=25`
- `GET /api/v1/finance/payouts`
- `POST /api/v1/finance/payouts` with `{"amount":"250000.00","bank_account_ref":"secure-bank-ref"}`

Admin:
- `POST /api/v1/admin/finance/sales`
- `POST /api/v1/admin/finance/commission-policies`
- `GET /api/v1/admin/finance/commission-policies`
- `GET /api/v1/admin/finance/report`
- `POST /api/v1/admin/finance/payouts/{id}/settle` with action `approve`, `reject`, or `settle`.

Sale example:
```json
{
  "seller_user_id": 42,
  "order_id": "ORDER-10001",
  "category_id": "electronics",
  "gross_amount": "1250000.00"
}
```
Policy example:
```json
{
  "seller_user_id": null,
  "category_id": null,
  "commission_percent": "10.00",
  "active": true
}
```
A more specific seller/category policy wins over a global policy.

## Accounting notes
Amounts are stored as MySQL `DECIMAL(14,2)`, currency is UZS, and API monetary inputs are decimal strings. The ledger records gross sale as credit and marketplace commission as debit. Seller balance is ledger credits minus debits. Payouts reduce balance only when settled; pending/approved payouts reserve available balance.

## Limitations before production
- Default 10% commission is only a placeholder. Admin must configure agreed commercial rates before real transactions.
- Sale posting is an admin endpoint for this phase; it is not yet connected to Order/Saga events. Never use it as a public buyer endpoint.
- The service creates a seller finance account when the first sale is posted. Seller approval does not yet provision the finance account.
- Bank details are represented by `bank_account_ref`; no bank API integration or payout transfer is implemented.
- Payout reservation uses application-level checks; concurrent financial workflows need stronger locking and idempotency.
- No refunds/chargebacks, tax withholding, invoices, VAT, multi-currency, reconciliation, accounting exports, or audit-event outbox yet.
- Identity role claims and finance service use shared HS256 secret. Production should move to asymmetric signing and secret management.
- Existing MySQL volume does not auto-run new init scripts. Apply a reviewed migration to existing databases; do not delete volumes.
- No remote deployment performed.

## Local startup
Set `JWT_SECRET` to a secure value of at least 32 characters, then run:
`docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build`
