# ALIBOZAR — Phase 24: Returns & Refunds Service

## Delivered
- Independent Returns Service, port 8103, database `alibozar_returns`.
- Customer return request submission and own-request listing/detail.
- Reason codes: defective, damaged in delivery, wrong item, missing parts, not as described, changed mind, other.
- One request per order item per customer enforced by a database unique key.
- Admin workflow with explicit allowed transitions:
  `requested -> approved|rejected`,
  `approved -> in_transit|received|closed`,
  `in_transit -> received|closed`,
  `received -> inspected|closed`,
  `inspected -> refund_pending|closed`,
  `refund_pending -> refunded|closed`,
  `rejected -> closed`.
- Status history with actor, note and timestamps.
- Refund record creation only after a return reaches `refund_pending`.
- Refund operator status lifecycle: pending -> submitted_to_provider -> completed|failed; pending may also be cancelled.
- Admin refund status changes are transactionally locked.

## API via Gateway
Customer:
- `POST /api/v1/returns`
  `{order_id, order_item_ref, product_id, quantity, reason_code, customer_note?}`
- `GET /api/v1/returns/mine`
- `GET /api/v1/returns/{return_uuid}`

Admin:
- `GET /api/v1/admin/returns?status=all|requested|approved|rejected|in_transit|received|inspected|refund_pending|refunded|closed`
- `PATCH /api/v1/admin/returns/{return_uuid}/status`
  `{status, note?}`
- `POST /api/v1/admin/returns/{return_uuid}/refunds`
  `{amount, currency?, payment_intent_id?}`
- `PATCH /api/v1/admin/refunds/{refund_uuid}/status`
  `{status, provider_reference?, failure_reason?}`

## Important limitations
- The service does NOT call the Payment provider or Payment Service refund API. A refund record is created as `pending`; an authorized operator must submit the refund through the actual provider and then update the status based on provider confirmation. `completed` is not proof independently verified by this service.
- Order ID, order item reference, product ID, purchased quantity, customer ownership, payment intent ownership and refundable amount are not cross-validated against Order/Payment/Fulfillment services yet. Customer identity is taken from the verified JWT, but the supplied order/item details are not verified. Admin must independently verify before approval/refund.
- No return shipping label/carrier integration, warehouse inspection UI, stock restock, partial item-level return policy, return windows, reason-specific policy engine, seller dispute process, tax/accounting adjustment, or notifications.
- Refund amount is operator-entered and not automatically calculated from original order/payment.
- No Docker/MySQL end-to-end tests were run.

## Deployment
Not deployed. No server, domain, hosting, or production resources were changed.
