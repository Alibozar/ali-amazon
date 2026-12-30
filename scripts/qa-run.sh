#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
PASS=0; FAIL=0; SKIP=0
run_check() {
  local label="$1"; shift
  printf '\n[QA] %s\n' "$label"
  if "$@"; then echo "[PASS] $label"; PASS=$((PASS+1))
  else echo "[FAIL] $label"; FAIL=$((FAIL+1)); fi
}
run_check "Go API Gateway tests" bash -lc "cd '$ROOT/api-gateway' && go test ./..."
run_check "PHP syntax validation" bash -lc "find '$ROOT' -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l >/tmp/alibozar-php-lint.log"
run_check "JavaScript syntax validation" bash -lc "find '$ROOT/admin-panel' -type f -name '*.js' -print0 | xargs -0 -r -n1 node --check"
run_check "Shell script syntax validation" bash -lc "find '$ROOT/scripts' -type f -name '*.sh' -print0 | xargs -0 -r -n1 bash -n"
run_check "Event envelope contract fixtures" bash "$ROOT/scripts/test-event-contracts.sh"
run_check "Outbox retry/dead-letter contract" bash "$ROOT/scripts/test-outbox-reliability.sh"
run_check "Saga timeout and compensation recovery" bash "$ROOT/scripts/test-saga-recovery.sh"
run_check "WMS command reliability and multi-line contract" bash "$ROOT/scripts/test-wms-command-reliability.sh"
run_check "Order lifecycle and multi-reservation Saga integration" bash "$ROOT/scripts/test-order-saga-lifecycle.sh"
run_check "Fulfillment and Shipping event integration" bash "$ROOT/scripts/test-fulfillment-shipping-integration.sh"
run_check "Multi-warehouse split shipment management" bash "$ROOT/scripts/test-split-shipment-management.sh"
run_check "Warehouse picking, barcode and packing workflow" bash "$ROOT/scripts/test-warehouse-picking-packing.sh"
run_check "Warehouse staff and operational dashboard" bash "$ROOT/scripts/test-warehouse-staff-dashboard.sh"
run_check "Phase 46 production security and integration foundation" bash "$ROOT/scripts/test-phase46-security-integration.sh"
run_check "Phase 47 database migration manager and schema versioning" bash "$ROOT/scripts/test-phase47-migrations.sh"
run_check "Phase 48 database backup, restore and disaster recovery" bash "$ROOT/scripts/test-phase48-backup-restore.sh"
run_check "Phase 49 centralized monitoring, logging and alerting" bash "$ROOT/scripts/test-phase49-monitoring.sh"
run_check "Phase 50 centralized authentication and security hardening" bash "$ROOT/scripts/test-phase50-auth-security.sh"
run_check "Phase 51 signed service-to-service authentication" bash "$ROOT/scripts/test-phase51-service-auth.sh"
run_check "Phase 52 replay defense and request body integrity" bash "$ROOT/scripts/test-phase52-replay-integrity.sh"
run_check "Phase 53 network segmentation and mTLS readiness" bash "$ROOT/scripts/test-phase53-network-security.sh"
run_check "Phase 54 mTLS PKI and certificate lifecycle" bash "$ROOT/scripts/test-phase54-mtls-pki.sh"
run_check "Phase 55 API Gateway mTLS listener and client certificate enforcement" bash "$ROOT/scripts/test-phase55-mtls-gateway.sh"
run_check "Phase 56 Gateway-to-upstream mTLS client transport" bash "$ROOT/scripts/test-phase56-upstream-mtls.sh"
run_check "Phase 57 PHP service mTLS frontends and private backend ports" bash "$ROOT/scripts/test-phase57-php-mtls-frontends.sh"
run_check "Phase 57 Nginx mandatory client certificate handshake" bash "$ROOT/scripts/test-phase57-nginx-mtls-handshake.sh"
run_check "Phase 58 Checkout-to-service mTLS client and trust policy" bash "$ROOT/scripts/test-phase58-checkout-service-mtls.sh"
run_check "Phase 59 RabbitMQ mutual TLS and workload client profiles" bash "$ROOT/scripts/test-phase59-rabbitmq-mtls.sh"
run_check "Phase 60 MySQL TLS transport, PDO client certificates and workload identities" bash "$ROOT/scripts/test-phase60-mysql-mtls.sh"
run_check "Phase 61 database workload identities and least-privilege grants" bash "$ROOT/scripts/test-phase61-db-identities.sh"
run_check "Checkout Customer Address and Shipping Quote integration" bash "$ROOT/scripts/test-checkout-address-shipping-quote.sh"
run_check "Checkout to Order and Saga integration" bash "$ROOT/scripts/test-checkout-order-saga-integration.sh"
bash "$ROOT/scripts/test-customer-address-delivery-quote.sh"
run_check "Catalog–Inventory–Warehouse integration" bash "$ROOT/scripts/test-catalog-inventory-warehouse.sh"
run_check "Multi-warehouse allocation and reservation contract" bash "$ROOT/scripts/test-multi-warehouse-allocation.sh"
run_check "Catalog multi-warehouse routing and checkout handoff" bash "$ROOT/scripts/test-catalog-multi-warehouse-routing.sh"
if command -v docker >/dev/null 2>&1; then
  run_check "Docker Compose configuration" docker compose -f "$ROOT/docker-compose.yml" -f "$ROOT/api-gateway/docker-compose.gateway.yml" config --quiet
else
  echo "[SKIP] Docker Compose runtime/config validation: Docker CLI unavailable"; SKIP=$((SKIP+1))
fi
echo
echo "QA SUMMARY: passed=$PASS failed=$FAIL skipped=$SKIP"
if (( FAIL > 0 )); then exit 1; fi
