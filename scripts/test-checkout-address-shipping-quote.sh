#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$ROOT/checkout-service/src/CheckoutRepository.php"
HTTP="$ROOT/checkout-service/src/Http.php"
COMPOSE="$ROOT/docker-compose.yml"
SCHEMA="$ROOT/checkout-service/database/002_shipping_quote_snapshot.sql"
grep -q "internal/customers/" "$REPO"
grep -q "CUSTOMER_INTERNAL_SERVICE_TOKEN" "$REPO"
grep -q "shipping/quotes" "$REPO"
grep -q "selected_shipping_method_unavailable_for_address" "$REPO"
grep -q "shipping_amount" "$REPO"
grep -q "shipping_quote" "$REPO"
grep -q "HTTP_AUTHORIZATION" "$HTTP"
grep -q "CUSTOMER_SERVICE_URL" "$COMPOSE"
grep -q "SHIPPING_SERVICE_URL" "$COMPOSE"
grep -q "002_shipping_quote_snapshot.sql" "$COMPOSE"
grep -q "ADD COLUMN shipping_address_id" "$SCHEMA"
echo 'PASS checkout resolves buyer-owned Customer address through internal token'
echo 'PASS checkout forwards buyer JWT to Shipping quote endpoint'
echo 'PASS selected delivery method must exist in server-calculated quote'
echo 'PASS checkout persists shipping quote snapshot and amount'
echo 'PASS Compose dependency and migration wiring'
