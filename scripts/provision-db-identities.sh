#!/usr/bin/env bash
# Provision least-privilege MySQL runtime accounts. This is an explicit operator action.
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
command -v docker >/dev/null || { echo 'Docker CLI is required' >&2; exit 2; }

# schema|account|password environment variable
IDENTITIES=(
  'alibozar_wms|alibozar_wms_app|DB_PASSWORD_WMS'
  'alibozar_order|alibozar_order_app|DB_PASSWORD_ORDER'
  'alibozar_payment|alibozar_payment_app|DB_PASSWORD_PAYMENT'
  'alibozar_saga|alibozar_saga_app|DB_PASSWORD_SAGA'
  'alibozar_fulfillment|alibozar_fulfillment_app|DB_PASSWORD_FULFILLMENT'
  'alibozar_pricing|alibozar_pricing_app|DB_PASSWORD_PRICING'
  'alibozar_catalog|alibozar_catalog_app|DB_PASSWORD_CATALOG'
  'alibozar_cart|alibozar_cart_app|DB_PASSWORD_CART'
  'alibozar_checkout|alibozar_checkout_app|DB_PASSWORD_CHECKOUT'
)

sql_escape() {
  local value="$1"
  value="${value//\\/\\\\}"
  value="${value//\'/\\\'}"
  printf '%s' "$value"
}

SQL="$(mktemp)"
trap 'rm -f "$SQL"' EXIT
for entry in "${IDENTITIES[@]}"; do
  IFS='|' read -r schema account variable <<<"$entry"
  password="${!variable:-}"
  [[ ${#password} -ge 32 ]] || { echo "$variable must be set to a random password of at least 32 characters" >&2; exit 2; }
  escaped="$(sql_escape "$password")"
  cat >>"$SQL" <<SQL
CREATE USER IF NOT EXISTS '${account}'@'%' IDENTIFIED BY '${escaped}' REQUIRE X509;
ALTER USER '${account}'@'%' IDENTIFIED BY '${escaped}' REQUIRE X509;
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES ON \`${schema}\`.* TO '${account}'@'%';
SQL
done

docker compose -f docker-compose.yml exec -T db sh -lc 'exec mysql --protocol=socket -uroot -p"$MYSQL_ROOT_PASSWORD"' <"$SQL"
echo 'Provisioned nine X509-required, schema-scoped runtime identities. No migration/DDL grants were issued.'
