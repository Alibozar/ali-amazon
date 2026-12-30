#!/usr/bin/env sh
set -eu
ROOT="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$ROOT"
if ! command -v docker >/dev/null 2>&1; then echo "ERROR: docker CLI not found"; exit 1; fi
if [ ! -f .env ]; then echo "ERROR: .env file is missing; copy .env.example and configure secrets"; exit 1; fi
JWT_SECRET="$(grep '^JWT_SECRET=' .env | tail -n 1 | cut -d= -f2- || true)"
if [ "${#JWT_SECRET}" -lt 32 ]; then echo "ERROR: JWT_SECRET must be at least 32 characters"; exit 1; fi
docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml config -q
echo "PASS: Docker Compose configuration and minimum JWT secret length"
