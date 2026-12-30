#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for cmd in nginx curl openssl; do command -v "$cmd" >/dev/null 2>&1 || { echo "SKIP Nginx handshake test: $cmd unavailable"; exit 0; }; done
TMP="$(mktemp -d)"; NGINX_PID=''
cleanup(){ [[ -z "$NGINX_PID" ]] || kill "$NGINX_PID" 2>/dev/null || true; rm -rf "$TMP"; }
trap cleanup EXIT
export MTLS_PKI_DIR="$TMP/pki"
bash "$ROOT/scripts/mtls-pki.sh" init-ca >/dev/null 2>&1
bash "$ROOT/scripts/mtls-pki.sh" issue api-gateway >/dev/null 2>&1
bash "$ROOT/scripts/mtls-pki.sh" issue wms-mtls >/dev/null 2>&1
mkdir -p "$TMP/nginx/conf.d"
python3 - "$ROOT" "$TMP" <<'PY'
import sys
from pathlib import Path
root,tmp=Path(sys.argv[1]),Path(sys.argv[2])
s=(root/'mtls-frontends/conf.d/wms-mtls.conf').read_text()
s=s.replace('/run/alibozar-mtls/wms-mtls',str(tmp/'pki/wms-mtls')).replace('/run/alibozar-mtls/ca.crt',str(tmp/'pki/ca.crt')).replace('listen 8443 ssl;','listen 18443 ssl;').replace('  set $backend http://wms-api:8085;\n  proxy_pass $backend;','  return 200 "mtls-ok";')
(tmp/'nginx/conf.d/default.conf').write_text(s)
PY
cat > "$TMP/nginx/nginx.conf" <<EOF2
worker_processes 1;
pid $TMP/nginx/nginx.pid;
error_log $TMP/nginx/error.log;
events { worker_connections 32; }
http { include $TMP/nginx/conf.d/*.conf; }
EOF2
nginx -t -p "$TMP/nginx" -c "$TMP/nginx/nginx.conf" >/dev/null
nginx -p "$TMP/nginx" -c "$TMP/nginx/nginx.conf"
NGINX_PID="$(cat "$TMP/nginx/nginx.pid")"
sleep 0.3
curl --noproxy '*' --silent --show-error --fail --cacert "$TMP/pki/ca.crt" --cert "$TMP/pki/api-gateway/tls.crt" --key "$TMP/pki/api-gateway/tls.key" --resolve wms-mtls:18443:127.0.0.1 https://wms-mtls:18443/ | grep -q mtls-ok
if curl --noproxy '*' --silent --show-error --fail --cacert "$TMP/pki/ca.crt" --resolve wms-mtls:18443:127.0.0.1 https://wms-mtls:18443/ -o /dev/null 2>/dev/null; then
  echo 'Client without certificate was unexpectedly accepted' >&2; exit 1
fi
if curl --noproxy '*' --silent --show-error --fail --cacert "$TMP/pki/ca.crt" --cert "$TMP/pki/wms-mtls/tls.crt" --key "$TMP/pki/wms-mtls/tls.key" --resolve wms-mtls:18443:127.0.0.1 https://wms-mtls:18443/ -o /dev/null 2>/dev/null; then
  echo 'Non-Gateway workload certificate was unexpectedly accepted' >&2; exit 1
fi
echo 'PASS Nginx TLS 1.3 mTLS handshake: Gateway accepted; missing and non-Gateway client certificates rejected'
