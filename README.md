# Ali Amazon Marketplace

Amazon-inspired multi-vendor marketplace built as a greenfield project.

## Project status

Repository bootstrap. Implementation will proceed in verified phases; this repository is not yet production-ready.

## Planned architecture

- `apps/web` — React + TypeScript storefront and dashboards
- `services/api-gateway` — API gateway
- `services/identity` — authentication and identity
- `services/sellers` — seller onboarding and verification
- `services/catalog` — products and categories
- `services/inventory` — stock management
- `services/search` — product search
- `services/cart` — shopping cart
- `services/orders` — checkout and order lifecycle
- `services/payments` — payment integration boundary
- `services/commission` — commission and financial ledger
- `infra` — local infrastructure
- `docs` — architecture decisions and technical documentation

## Security

Never commit credentials, access tokens, private keys, or production secrets. Use `.env.example` for documented configuration placeholders.

## Development

Each service will include its own setup instructions and tests as implementation progresses.
