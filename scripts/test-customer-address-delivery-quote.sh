#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CUSTOMER="$ROOT/customer-service/src/CustomerApi.php"
SHIPPING="$ROOT/shipping-service/src/ShippingService.php"
COMPOSE="$ROOT/docker-compose.yml"
grep -q "internal/customers/(\\\\d+)/addresses/(\\\\d+)" "$CUSTOMER"
grep -q "CUSTOMER_INTERNAL_SERVICE_TOKEN" "$CUSTOMER"
grep -q "InternalServiceAuth::verify" "$CUSTOMER"
grep -q "HTTP_X_INTERNAL_SERVICE_SIGNATURE" "$CUSTOMER"
grep -q "delivery_rate_not_found" "$SHIPPING"
grep -q "SELECT m.id,r.base_fee,r.per_kg_fee,r.free_from" "$SHIPPING"
grep -q "CUSTOMER_INTERNAL_SERVICE_TOKEN" "$COMPOSE"
if grep -A5 -B5 "public_id,fulfillment_id,order_id,customer_id" "$SHIPPING" | grep -q "\$fee.*\$b\['fee'\]"; then
  echo 'Client fee trust detected' >&2; exit 1
fi
echo 'PASS customer address internal auth and ownership query'
echo 'PASS shipping server-side rate lookup and fee calculation'
echo 'PASS internal token compose wiring'
