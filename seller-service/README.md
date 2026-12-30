# ALIBOZAR Seller Management Service — Phase 17

## Scope
Seller onboarding for legal entities, YATT (individual entrepreneurs), and individuals where legally permitted; document metadata; admin review; approved seller directory; role update through Identity DB.

## API via API Gateway
Base path: `/api/v1/sellers`

| Method | Path | Role | Purpose |
|---|---|---|---|
| POST | `/applications` | authenticated buyer | Submit seller application |
| GET | `/me` | authenticated user | Read own application |
| GET | `/directory` | authenticated user | Approved seller directory |
| GET | `/admin/seller-applications?status=pending&page=1&limit=25` | admin | Review queue |
| PATCH | `/admin/seller-applications/{id}` | admin | Approve, reject, suspend |

Application JSON example:
```json
{
  "seller_type": "legal_entity",
  "legal_name": "Example LLC",
  "tax_id": "123456789",
  "phone": "+998...",
  "address": "Tashkent, Uzbekistan",
  "documents": [
    {
      "document_type": "registration_certificate",
      "storage_key": "seller-docs/temporary/registration.pdf",
      "original_name": "registration.pdf",
      "mime_type": "application/pdf"
    }
  ]
}
```

Review JSON:
```json
{"action":"approve","note":"Documents reviewed"}
```
`action` may be `approve`, `reject`, or `suspend`. Rejection and suspension require a note.

## Document security
This phase stores document metadata and an object-storage key only. It does not accept or upload file bytes, scan files, verify signatures, validate official registries, or confirm the legal validity of documents. Do not expose private storage keys in a public API. A secure private object-storage adapter, malware scanning, MIME/content validation, and access-controlled download URLs are still required.

## Security / limitations
- JWT is verified again in Seller Service with the same HS256 secret/issuer/audience as Identity and Gateway.
- Public seller registration never accepts a requested role; all applications are reviewed by admin.
- Approval changes the user's Identity role to `seller`. The user should log in again to obtain a token with seller permissions.
- Identity and Seller databases are separate schemas but the admin review updates them using two PDO connections. This is not a distributed transaction; reconciliation/outbox handling is required before production.
- Suspension demotes seller role to buyer but does not block the buyer account.
- Tax ID uniqueness, jurisdiction-specific document requirements, legal registry checks, bank account verification, beneficial-owner screening, sanctions checks, and Uzbekistan-specific compliance rules are not implemented.
- Existing MySQL volume will not execute the new init SQL automatically. Apply a reviewed migration to existing DBs; never delete a data volume to force initialization.
- No production deployment performed.

## Local startup
Set `JWT_SECRET` (at least 32 characters) in the environment, then:
`docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml up -d --build`
