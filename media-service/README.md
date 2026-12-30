# Media & File Storage Service — Phase 21

Private file storage API for product images, seller documents, support attachments and general files.
The current storage driver is a private local Docker volume; object keys are random and never expose
the underlying filesystem path. Uploads require seller/admin role and accept JPEG, PNG, WebP or PDF
with a configurable size limit (default 10 MiB). Downloads are owner/admin scoped and served as
attachments with `nosniff`.

## Routes
- POST `/api/v1/media/upload` — multipart form fields `file`, `purpose`
- GET `/api/v1/media` — list caller's active files (admin sees all)
- GET `/api/v1/media/{id}` — metadata
- GET `/api/v1/media/{id}/content` — private file download
- DELETE `/api/v1/media/{id}` — delete own file or admin delete
- GET `/health` — direct service health

## Boundaries
No public CDN URLs, S3/MinIO adapter, image resizing/thumbnail generation, malware scanning,
document OCR, signed temporary URLs, product-catalog linkage, seller KYC workflow linkage,
support-ticket attachment linkage, or object lifecycle cleanup job is implemented. The private
local volume is a development baseline; production should use encrypted object storage and a
malware-scanning pipeline. Do not expose the storage volume publicly.
