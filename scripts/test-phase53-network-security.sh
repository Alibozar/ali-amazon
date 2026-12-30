#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OVERLAY="$ROOT/docker-compose.security.yml"
DOC="$ROOT/PHASE-53-NETWORK-SEGMENTATION-MTLS-READINESS.md"
[[ -s "$OVERLAY" ]]
[[ -s "$DOC" ]]
for network in edge service_mesh data_plane; do grep -q "^  $network:" "$OVERLAY"; done
# Internal networks must not be exposed as externally-routed Compose networks.
grep -A3 '^  service_mesh:' "$OVERLAY" | grep -q 'internal: true'
grep -A3 '^  data_plane:' "$OVERLAY" | grep -q 'internal: true'
# Public entry points are deliberately limited to gateway/admin.
grep -q '^  api-gateway:' "$OVERLAY"
grep -q '^  admin-panel:' "$OVERLAY"
# API services with base host port mappings must have their mappings reset.
for service in wms-api order-api payment-api saga-orchestrator-api pricing-api catalog-api search-api cart-api checkout-api identity-api seller-api media-api notification-api customer-api seller-finance-api review-api promotion-api returns-api analytics-api; do
  grep -A2 "^  $service:" "$OVERLAY" | grep -q 'ports: !reset \[\]' || { echo "Missing host-port reset: $service" >&2; exit 1; }
done
# Datastores must not join edge.
for service in db rabbitmq opensearch; do
  grep -A2 "^  $service:" "$OVERLAY" | grep -q 'networks: \[data_plane\]' || { echo "Invalid data-plane assignment: $service" >&2; exit 1; }
done
# Documentation must not overclaim that mTLS is already enabled.
grep -q 'mTLS deployment contract (not activated by this phase)' "$DOC"
echo 'Phase 53 network segmentation checks: PASS'
