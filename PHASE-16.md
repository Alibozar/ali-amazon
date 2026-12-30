# ALIBOZAR — Phase 16: Identity & Access Management

Identity Service is added with buyer registration, login, HS256 access tokens, refresh-token
rotation, logout and current-user lookup. API Gateway routes `/api/v1/auth` and leaves only
register/login/refresh public; `/me` and logout require a valid access token.
See `identity-service/README.md` for API and security limitations.

No remote deployment was performed. Existing MySQL persistent volumes will not automatically
run new init scripts; apply a reviewed migration without deleting existing data.
