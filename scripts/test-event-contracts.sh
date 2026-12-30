#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php "$ROOT/scripts/validate-event.php" "$ROOT/tests/event-fixtures.valid.json"
if php "$ROOT/scripts/validate-event.php" "$ROOT/tests/event-fixtures.invalid.json"; then
  echo "Invalid fixture unexpectedly passed" >&2; exit 1
else
  echo "Invalid fixture correctly rejected"
fi
