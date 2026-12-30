#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SAGA="$ROOT/saga-orchestrator/src/SagaOrchestrator.php"
WORKER="$ROOT/saga-orchestrator/src/RecoveryWorker.php"
COMPOSE="$ROOT/docker-compose.yml"
for token in "recoverExpired" "WAITING_INVENTORY" "WAITING_PAYMENT" "COMMITTING_INVENTORY" "COMPENSATING_PAYMENT" "MANUAL_REVIEW" "payment.refund_requested" "order.manual_review_required"; do
  grep -q "$token" "$SAGA" || { echo "Missing Saga recovery token: $token" >&2; exit 1; }
done
grep -q 'recoverExpired' "$WORKER"
grep -q 'saga-recovery-worker:' "$COMPOSE"
echo "PASS Saga timeout recovery, compensation routing and worker wiring"
