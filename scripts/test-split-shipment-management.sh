#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
F="$ROOT/fulfillment-service"; S="$ROOT/shipping-service"
fail(){ echo "[FAIL] $1" >&2; exit 1; }
grep -q 'createSplitShipments' "$F/src/FulfillmentService.php" || fail 'split shipment service missing'
grep -q 'shipment_allocations_must_exactly_cover_fulfillment_items' "$F/src/FulfillmentService.php" || fail 'allocation completeness check missing'
grep -q 'split_plan_hash' "$F/src/FulfillmentService.php" || fail 'split plan idempotency hash missing'
grep -q 'fulfillment.shipment.created' "$F/src/FulfillmentService.php" || fail 'shipment outbox event missing'
grep -q 'split-shipments' "$F/src/Http.php" || fail 'split shipment endpoint missing'
grep -q 'fulfillment.shipment.created' "$S/src/FulfillmentEventConsumer.php" || fail 'shipping split event subscription missing'
grep -q 'AWAITING_WEIGHT_DATA' "$S/src/FulfillmentEventConsumer.php" || fail 'missing weight data state'
grep -q 'uq_delivery_fulfillment_shipment' "$S/database/migrations/003_split_shipment_jobs.sql" || fail 'per-shipment delivery uniqueness missing'
grep -q 'fulfillment_shipment_id' "$S/src/FulfillmentEventConsumer.php" || fail 'delivery job not linked to shipment'
echo 'Split shipment management static contracts: PASS'
