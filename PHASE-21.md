# ALIBOZAR — Phase 21: Media & File Storage Service

## Delivered
- Separate PHP 8.3 Media API on port 8100 with its own MySQL metadata database.
- Private local-volume storage using cryptographically random object keys.
- Multipart upload for JPEG, PNG, WebP and PDF; default maximum size 10 MiB.
- Purpose metadata: product_image, seller_document, support_attachment and general.
- SHA-256 integrity hash and detected MIME type stored.
- Owner-scoped metadata listing, metadata lookup, content download and deletion.
- Seller/admin upload authorization and HS256 JWT verification.
- API Gateway route, seller permissions, Docker Compose service and persistent volume.

## API
- `POST /api/v1/media/upload` — multipart fields `file`, `purpose`
- `GET /api/v1/media`
- `GET /api/v1/media/{id}`
- `GET /api/v1/media/{id}/content`
- `DELETE /api/v1/media/{id}`

## Not implemented
No S3/MinIO adapter, public CDN, temporary signed URLs, image resizing, thumbnails, malware scanning,
OCR, product-catalog linkage, seller KYC linkage, support-ticket attachment linkage or cleanup worker.
The current local volume is a development baseline, not production object storage.

## Validation
See `PHASE-21-VALIDATION.md`. No production deployment was performed.
