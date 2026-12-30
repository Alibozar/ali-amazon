# Phase 57 — PHP Microservice mTLS Frontends

## Implemented
- Opt-in Compose overlay with TLS 1.3 Nginx mTLS frontends for 20 PHP API services present in the base Compose file.
- Mandatory client certificate validation against the internal CA and interim Gateway subject-CN restriction.
- Private backend Compose ports; host-published plaintext API ports removed.
- Gateway mTLS mode routes to `<service>-mtls:8443`; non-mTLS mode remains unchanged.
- PKI allow-list, structural test and QA integration updated.

## Rollout
1. Issue `api-gateway` and each frontend alias certificate using `scripts/mtls-pki.sh`; after the CA and Gateway certificate exist, `bash scripts/issue-mtls-frontend-certs.sh` issues the 20 frontend certificates without overwriting existing material.
2. Start the base Compose stack, `docker-compose.mtls-frontends.yml`, and Gateway overlay together.
3. Set `UPSTREAM_MTLS_ENABLED=true` only after staging handshake and full-route tests pass.

## Limitations
- Docker Compose runtime was not executed in this environment.
- `/api/v1/shipping` references `shipping-api`, absent from base Compose.
- CN check is interim; production requires SAN/SPIFFE URI workload identity, revocation and automated rotation.
- Database, RabbitMQ, OpenSearch and non-HTTP worker traffic are not covered by these HTTP frontends.
