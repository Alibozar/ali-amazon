# ALIBOZAR Identity & Access Management — Phase 16

## Nimalar qo‘shildi
- Buyer uchun email/parol orqali ro‘yxatdan o‘tish.
- Login va HS256 JWT access token chiqarish.
- Refresh tokenni DBda faqat SHA-256 hash ko‘rinishida saqlash.
- Refresh token rotation: ishlatilgan token bekor qilinadi va yangisi chiqariladi.
- Logout orqali refresh tokenni bekor qilish.
- `/me` orqali token egasini aniqlash.
- `buyer`, `seller`, `admin` rollari va boshlang‘ich permission mapping.

## API
Base URL: `http://localhost:8000/api/v1/auth`

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/register` | Public | Buyer registration |
| POST | `/login` | Public | Access + refresh token |
| POST | `/refresh` | Public | Rotate refresh token |
| POST | `/logout` | JWT required | Revoke refresh token |
| GET | `/me` | JWT required | Current user |

## Local startup
Set the same `JWT_SECRET`, `JWT_ISSUER`, and `JWT_AUDIENCE` for Identity and API Gateway.
`JWT_SECRET` must be at least 32 characters. Then run:
`docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build`

## Security / known limitations
- Public registration can create `buyer` only. Seller/admin assignment must be an audited administrative workflow; do not trust a client-supplied role.
- Password minimum is 12 characters; Argon2id is used for password hashing.
- Refresh tokens are one-time rotated and stored hashed. Access JWTs remain valid until expiry; logout does not revoke an already-issued access token.
- Gateway currently uses HS256 shared secret. Production should prefer asymmetric signing (e.g. RS256/EdDSA), key rotation, secret manager and JWKS.
- No email verification, password reset, MFA, brute-force account lockout, CAPTCHA, device/session management, audit-event pipeline, or seller KYC workflow yet.
- Gateway rate limiter remains process-local, not distributed. Login/register abuse protection needs stronger edge/Redis controls.
- The MySQL init script runs only when the DB volume is initialized for the first time. Existing persistent volumes need a controlled manual migration; do not delete volumes.
- No remote deployment performed.

## Testing
Run PHP syntax checks with `php -l` for all files. Full MySQL/container E2E tests require Docker and were not run in this build environment.
