#!/bin/sh
set -eu
ROOT="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
count=0
find "$ROOT/src" "$ROOT/payment-service/src" -type f -name '*.php' -print | while IFS= read -r f; do php -l "$f" >/dev/null; done
php -l "$ROOT/src/EventConsumer.php"
php -l "$ROOT/payment-service/src/RefundCommandConsumer.php"
php -l "$ROOT/payment-service/src/FinalizeRefund.php"
python3 - "$ROOT/docker-compose.yml" <<'PY'
import sys
try:
 import yaml
 with open(sys.argv[1], encoding='utf-8') as f: yaml.safe_load(f)
 print('compose_yaml=PASS')
except ImportError:
 print('compose_yaml=SKIP (PyYAML unavailable)')
PY
for needle in 'wms.reservation.create_requested' 'wms.reservation.commit_requested' 'wms.reservation.release_requested'; do grep -q "$needle" "$ROOT/src/EventConsumer.php"; done
grep -q 'payment.refund_requested' "$ROOT/payment-service/src/RefundCommandConsumer.php"
grep -q 'uq_refund_intent' "$ROOT/payment-service/database/003_refunds.sql"
grep -q "phase33_requires_exactly_one_inventory_line" "$ROOT/src/EventConsumer.php"
grep -q "payment.refunded" "$ROOT/payment-service/src/FinalizeRefund.php"
echo 'phase33_contracts=PASS'
echo 'runtime_docker_mysql_rabbitmq=NOT_RUN'
