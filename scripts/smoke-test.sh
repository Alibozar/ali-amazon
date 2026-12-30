#!/usr/bin/env sh
set -eu
BASE_URL="${BASE_URL:-http://127.0.0.1:8000}"
PANEL_URL="${PANEL_URL:-http://127.0.0.1:8081}"
check_code() {
  url="$1"; expected="$2"; label="$3"
  code="$(curl -sS -o /tmp/alibozar-smoke-body -w '%{http_code}' "$url" || true)"
  if [ "$code" != "$expected" ]; then
    echo "FAIL: $label expected HTTP $expected, got $code"
    cat /tmp/alibozar-smoke-body 2>/dev/null || true
    exit 1
  fi
  echo "PASS: $label (HTTP $code)"
}
check_code "$BASE_URL/health" 200 "API Gateway health"
check_code "$BASE_URL/api/v1/admin/analytics/dashboard" 401 "Protected analytics route rejects anonymous access"
check_code "$PANEL_URL/" 200 "Admin panel frontend"
