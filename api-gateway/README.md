# ALIBOZAR API Gateway — Phase 15

## Vazifa
Tashqi mijozlar uchun yagona kirish nuqtasi: JWT HS256 tekshiruvi, allowlist routing, permission tekshiruvi, request ID, xavfsizlik headerlari va oddiy rate limiting.

## Ishga tushirish
1. `api-gateway/.env.example` asosida root `.env` faylini yarating va `JWT_SECRET` ni kamida 32 belgili tasodifiy maxfiy qiymatga almashtiring.
2. `docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build` buyrug‘ini bajaring.
3. Tashqi API `http://localhost:8000` da tinglaydi.

> Bu buyruq faqat lokal/dev muhit uchun. Serverga deploy qilinmagan.

## Route mapping
| Gateway prefix | Upstream |
|---|---|
| `/api/v1/wms` | `wms-api:8085` |
| `/api/v1/orders` | `order-api:8086` |
| `/api/v1/payments` | `payment-api:8087` |
| `/api/v1/sagas` | `saga-orchestrator-api:8088` |
| `/api/v1/fulfillments` | `fulfillment-api:8089` |
| `/api/v1/products` | `catalog-api:8090` |
| `/api/v1/search` | `search-api:8091` |
| `/api/v1/prices`, `/api/v1/quotes` | `pricing-api:8092` |
| `/api/v1/cart` | `cart-api:8093` |
| `/api/v1/checkouts` | `checkout-api:8094` |

## JWT contract
Header: `Authorization: Bearer <JWT>`. Header alg must be `HS256`, typ `JWT`.
Required claims: `sub`, `role`, `iss`, `aud`, `exp`; optional `nbf`, `permissions`.
`iss` defaults to `alibozar-identity`; `aud` defaults to `alibozar-api`.
Permissions format: `/api/v1/products:read`, `/api/v1/products:write`, `/api/v1/products:*`; `admin` role bypasses route permission checks.

## Rate limiting
Default 120 requests per client IP per rolling minute. This implementation is process-local and resets on restart. It is NOT distributed across multiple gateway replicas. For production, replace with Redis-backed or edge-proxy rate limiting.

## Muhim xavfsizlik chegaralari
- Gateway JWT ni tekshiradi, lekin token chiqaruvchi Identity Service ushbu bosqichda yaratilmagan.
- Upstream servislar hali mustaqil auth tekshiruvini qilmaydi; ichki tarmoqdan to‘g‘ridan-to‘g‘ri kirishni firewall/network bilan cheklash kerak.
- `X-Authenticated-*` headerlari faqat gateway ichki tarmog‘ida ishonchli. Upstream servislar tashqi klientdan kelgan shu headerlarga ishonmasligi kerak.
- HS256 shared secret barcha issuer/gateway joylarida xavfsiz boshqarilishi kerak. Production uchun secret manager va rotatsiya talab etiladi.
- `TRUST_PROXY=true` faqat ishonchli reverse proxy mavjud bo‘lsa yoqilsin.
- CORS policy hozircha ochilmagan; browser originlari aniq belgilanmaguncha wildcard yoqilmaydi.
- Rate limit process-local; observability, distributed tracing, metrics va audit-log keyingi bosqichlarda kuchaytiriladi.

## Tekshiruv
`go test ./...` gateway unit testlarini ishga tushiradi. Docker image build va to‘liq servislararo E2E test alohida bajarilishi kerak.

## Phase 50 security hardening

- `/api/v1/auth` is explicitly routed to `identity-api:8095`; register/login/refresh are public, while `/me` and logout remain JWT-protected.
- Before proxying, the Gateway strips client-supplied `X-Authenticated-*`, `X-Buyer-ID`, `Forwarded`, `X-Forwarded-*`, and `X-Real-IP` headers. It then sets identity headers only from a successfully validated JWT.
- The bearer token is still forwarded so upstream services can independently validate it. Services must not trust identity headers from any path that bypasses the Gateway.
- Set `TRUST_PROXY=true` only when a trusted edge proxy overwrites `X-Forwarded-For`; otherwise keep it false.
- These changes do not establish complete service-level authorization or production readiness; see `PHASE-50-CENTRALIZED-AUTH-AUTHORIZATION-SECURITY-HARDENING.md`.

## Optional inbound mTLS listener

The Gateway can expose an additional TLS 1.3 listener that requires a client certificate signed by the configured CA. Provision the `api-gateway` workload certificate with `scripts/mtls-pki.sh`, then set `MTLS_LISTEN_ADDR=:8443`, `MTLS_CERT_FILE`, `MTLS_KEY_FILE`, and `MTLS_CLIENT_CA_FILE`. `DISABLE_HTTP_LISTENER=true` disables the legacy plaintext listener; only enable it after all intended callers and ingress paths have working client certificates. See `PHASE-55-GATEWAY-MTLS-ENFORCEMENT.md`. The local CA is not suitable for production.


## Phase 56 — Gateway-to-upstream mTLS client

The Gateway now has an opt-in TLS 1.3 client transport for upstream calls. Set `UPSTREAM_MTLS_ENABLED=true` and provide the Gateway workload certificate/key plus the CA that issued upstream service certificates. When enabled, allowlisted upstream URLs are switched from `http://` to `https://`; Go verifies the upstream DNS SAN against the service hostname and presents the Gateway client certificate. Missing or invalid certificate inputs fail startup.

**Rollout warning:** this switch must remain `false` until every route target enabled behind this Gateway has a TLS listener with a server certificate whose SAN matches its Compose service name and which requires/validates the Gateway client certificate. Current PHP services use PHP's built-in HTTP server and do not yet expose native TLS listeners. Therefore Phase 56 delivers the Gateway outbound mTLS client foundation and tests, not a completed all-service mTLS rollout. Do not enable globally in the current Compose stack.
