#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
(cd "$ROOT/api-gateway" && go test ./...)
grep -q 'func (g \*Gateway) serveMetrics' "$ROOT/api-gateway/internal/gateway/gateway.go"
grep -q 'alibozar_gateway_requests_total' "$ROOT/api-gateway/internal/gateway/gateway.go"
grep -q 'route="unmatched"' "$ROOT/api-gateway/internal/gateway/gateway_test.go"
grep -q 'Addr: ":9091"' "$ROOT/api-gateway/cmd/gateway/main.go"
grep -q 'targets: \["api-gateway:9091"\]' "$ROOT/monitoring/prometheus/prometheus.yml"
test -s "$ROOT/monitoring/prometheus/prometheus.yml"
test -s "$ROOT/monitoring/prometheus/alerts.yml"
test -s "$ROOT/monitoring/grafana/dashboards/alibozar-platform.json"
test -s "$ROOT/monitoring/loki/config.yml"
test -s "$ROOT/monitoring/promtail/config.yml"
python3 - "$ROOT" <<'PY'
import json,sys
from pathlib import Path
root=Path(sys.argv[1])
json.loads((root/"monitoring/grafana/dashboards/alibozar-platform.json").read_text())
for f in ["monitoring/prometheus/prometheus.yml","monitoring/prometheus/alerts.yml","monitoring/grafana/provisioning/datasources/datasources.yml","monitoring/grafana/provisioning/dashboards/provider.yml","monitoring/loki/config.yml","monitoring/promtail/config.yml","monitoring/docker-compose.monitoring.yml"]:
    p=root/f
    if not p.is_file() or not p.read_text().strip(): raise SystemExit("missing config: "+f)
print("Monitoring config inventory: PASS")
PY
echo "Phase 49 monitoring checks: PASS"
