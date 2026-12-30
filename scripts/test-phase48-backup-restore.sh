#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
for f in backup-db.sh verify-backup.sh restore-db.sh; do bash -n "$ROOT/scripts/$f"; done
grep -q -- '--all-databases' "$ROOT/scripts/backup-db.sh"
grep -q -- '--single-transaction' "$ROOT/scripts/backup-db.sh"
grep -q 'ALIBOZAR_CONFIRM_RESTORE' "$ROOT/scripts/restore-db.sh"
grep -q 'verify-backup.sh' "$ROOT/scripts/restore-db.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
printf 'CREATE DATABASE phase48_fixture;\n' | gzip -c > "$tmp/test.sql.gz"
(cd "$tmp" && sha256sum test.sql.gz > test.sql.gz.sha256)
bash "$ROOT/scripts/verify-backup.sh" "$tmp/test.sql.gz" >/dev/null
printf 'corrupt' >> "$tmp/test.sql.gz"
if bash "$ROOT/scripts/verify-backup.sh" "$tmp/test.sql.gz" >/dev/null 2>&1; then
  echo "Corrupt archive unexpectedly passed verification" >&2; exit 1
fi
if ALIBOZAR_CONFIRM_RESTORE=NO "$ROOT/scripts/restore-db.sh" "$tmp/test.sql.gz" >/dev/null 2>&1; then
  echo "Restore guard unexpectedly accepted invalid confirmation" >&2; exit 1
fi
echo "Phase 48 backup/restore safety checks: PASS"
