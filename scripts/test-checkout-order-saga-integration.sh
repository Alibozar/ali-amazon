#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
C="$ROOT/checkout-service"; O="$ROOT/order-service"; G="$ROOT/api-gateway/internal/gateway/gateway.go"
need(){ grep -Fq "$2" "$1" || { echo "missing contract: $2 in $1" >&2; exit 1; }; }
need "$C/src/CheckoutRepository.php" "function confirmOrder"
need "$C/src/CheckoutRepository.php" "checkout:"
need "$C/src/CheckoutRepository.php" "authoritative_warehouse_and_product_snapshot_required"
need "$C/src/CheckoutRepository.php" "shipping_address_snapshot"
need "$C/src/CheckoutRepository.php" "'seller_id'=>\$item['seller_id']"
need "$ROOT/pricing-service/src/Http.php" "\$_GET['seller_id']"
need "$ROOT/pricing-service/src/PricingRepository.php" "product_id=? AND seller_id=? AND is_active=1"
need "$ROOT/pricing-service/src/PricingRepository.php" "seller_id_required"
need "$O/src/Http.php" "/v1/internal/orders/from-checkout"
need "$O/src/Http.php" "internal_service_unauthorized"
need "$O/src/OrderService.php" "checkout_total_mismatch"
need "$O/src/OrderService.php" "shipping_amount"
need "$O/database/migrations/004_checkout_totals.sql" "uq_orders_checkout_id"
need "$G" 'req.Header.Set("X-Buyer-ID", claims.Sub)'
need "$G" 'req.URL.Path = "/v1/checkouts" + suffix'
echo "Checkout -> Order handoff and Saga amount contract: PASS"
