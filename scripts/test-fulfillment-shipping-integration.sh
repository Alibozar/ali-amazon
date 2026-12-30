#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
F="$ROOT/fulfillment-service"
S="$ROOT/shipping-service"
fail(){ echo "[FAIL] $1" >&2; exit 1; }
grep -q "order.ready_for_fulfillment" "$F/src/OrderReadyConsumer.php" || fail "Fulfillment consumer subscription missing"
grep -q "fulfillment_inbox" "$F/src/OrderReadyConsumer.php" || fail "Fulfillment inbox dedupe missing"
grep -q "AWAITING_DELIVERY_DETAILS" "$F/src/OrderReadyConsumer.php" || fail "Missing explicit address-pending state"
grep -q "fulfillment.created" "$S/src/FulfillmentEventConsumer.php" || fail "Shipping fulfillment subscription missing"
grep -q "shipping_inbox" "$S/src/FulfillmentEventConsumer.php" || fail "Shipping inbox dedupe missing"
grep -q "AWAITING_DELIVERY_DETAILS" "$S/src/FulfillmentEventConsumer.php" || fail "Shipping pending state missing"
grep -q "fulfillment-order-ready-consumer" "$ROOT/docker-compose.yml" || fail "Fulfillment worker not in Compose"
grep -q "shipping-fulfillment-consumer" "$ROOT/docker-compose.yml" || fail "Shipping worker not in Compose"
grep -q "003_order_ready_inbox.sql" "$ROOT/docs/PHASE36_FULFILLMENT_SHIPPING_INTEGRATION.md" || fail "Migration docs missing"
echo "Fulfillment and Shipping integration static contracts: PASS"
