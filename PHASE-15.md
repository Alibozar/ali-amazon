# ALIBOZAR — Phase 15: API Gateway

This archive contains the cumulative ALIBOZAR microservices project through Phase 15.
The API Gateway adds JWT HS256 validation, explicit route allowlisting, role/permission checks,
request IDs, security headers, and process-local rate limiting.

Run locally:
`docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build`

Set `JWT_SECRET` in the environment before starting. No remote deployment or server changes
were performed. See `api-gateway/README.md` for routes, JWT claims, limitations, and security notes.
