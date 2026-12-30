#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
services=(order-service payment-service saga-orchestrator fulfillment-service catalog-service)
for svc in "${services[@]}"; do
  migration="$ROOT/$svc/database/migrations/002_outbox_reliability.sql"
  publisher="$ROOT/$svc/src/OutboxPublisher.php"
  test -s "$migration" || { echo "Missing migration: $migration" >&2; exit 1; }
  test -s "$publisher" || { echo "Missing publisher: $publisher" >&2; exit 1; }
  grep -q 'next_attempt_at' "$migration"
  grep -q 'dead_lettered_at' "$migration"
  grep -q 'locked_until' "$migration"
  grep -q 'last_error' "$migration"
  grep -q 'SKIP LOCKED' "$publisher"
  grep -q 'dead_lettered_at' "$publisher"
  grep -q 'next_attempt_at' "$publisher"
  echo "PASS $svc outbox retry contract"
done
