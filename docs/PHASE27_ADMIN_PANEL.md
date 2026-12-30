# Phase 27 — Admin Panel & Marketplace Management Dashboard

## Delivered
- Responsive Uzbek-language admin web interface (vanilla HTML/CSS/JS, no external CDN dependencies).
- Admin login through Identity API; admin role is checked after login.
- Access token kept in browser `sessionStorage` and cleared on logout/session failure.
- Sections: overview, orders, seller applications, products, finance/commission policies, shipping, customer support, reviews, promotions, analytics.
- Dashboard and sales analytics read from Phase 26 Analytics API.
- Order list endpoint added to Order Service (`GET /v1/orders?limit=50&offset=0&status=...`).
- API Gateway path rewrites corrected for orders, products, seller applications, admin finance, admin shipping and admin analytics.
- Nginx serves the admin UI and reverse-proxies `/api/` to the API Gateway on the same origin.
- Added `admin-panel` service to `api-gateway/docker-compose.gateway.yml` (intended to be merged with the root compose file as the existing gateway compose expects the backend services).

## Start (after configuration)
From the project root, merge the root compose and gateway compose files:
```bash
docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build
```
Then open `http://localhost:8081`.

## Important limitations
- The panel is a functional first admin UI foundation, not a complete enterprise back-office.
- Customer page currently reuses the admin customer-support queue because a general admin customer directory endpoint is not yet available.
- Existing services do not expose all requested list/filter/action APIs; unsupported screens show API errors rather than fabricated data.
- No CRUD workflows are exposed in the UI yet for commission policy editing, seller approval, review moderation, campaign creation, refunds or courier assignment.
- Browser sessionStorage reduces token persistence but does not replace hardened production session architecture, CSP, HTTPS, CSRF controls or XSS prevention.
- No browser-based end-to-end test, Docker runtime test, deployment or production configuration was performed.
