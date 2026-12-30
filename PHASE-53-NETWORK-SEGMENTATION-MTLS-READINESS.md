# PHASE 53 — Network Segmentation and mTLS Rollout Readiness

Date: 2026-12-30

## Scope and result

This phase adds a hardened Docker Compose network overlay. It is a coarse-grained network boundary, not a service mesh and not a claim that mTLS is active. The base Compose file previously published several application service ports directly on the host. The overlay clears host port publication for API services and places the gateway/admin entry points on an edge network, application services/workers on an internal service network, and stateful infrastructure on an internal data network.

## Network model

- `edge`: only API Gateway and admin panel. The gateway is the sole public API entry point; the admin panel reaches the gateway over this network.
- `service_mesh`: internal Docker network for gateway-to-service and service-to-service traffic.
- `data_plane`: internal Docker network for databases, RabbitMQ, OpenSearch, application services and workers that need them.
- API services have no host-published ports in the overlay. `expose` is not public host publication.
- DB, RabbitMQ and OpenSearch are not attached to the edge network.

## Apply in staging

Requires Docker Compose v2.24+ because the overlay uses the `!reset` merge tag.

```bash
docker compose \
  -f docker-compose.yml \
  -f api-gateway/docker-compose.gateway.yml \
  -f docker-compose.security.yml \
  config --quiet
```

Then review the rendered config and deploy only in a staging environment first. The overlay intentionally does not alter host port bindings for the API Gateway (`8000`) or admin panel (`8081`).

## mTLS deployment contract (not activated by this phase)

The PHP built-in servers and Go Gateway currently listen as plain HTTP inside the Compose network. Network segmentation alone does not encrypt or authenticate service transport. Before claiming mTLS, deploy a supported TLS-terminating sidecar/service proxy or update each service listener/client to use TLS with:

1. Private internal CA and separate certificate/key per workload.
2. SAN identity validation against an explicit service identity allowlist.
3. Client certificate required for every internal API listener.
4. Certificate renewal and trust-bundle overlap/rotation procedure.
5. Plaintext internal listener disabled after staged migration.
6. Negative tests for unknown CA, expired certificate, wrong SAN, missing client certificate and revoked identity.

Do not generate or commit production CA keys/certificates. Use a secret manager or orchestrator-managed secrets. The HMAC request signing from Phase 51/52 remains application-layer integrity protection and does not replace mTLS.

## Limitations

- Docker bridge networks provide coarse segmentation, not per-service allow/deny rules. Services sharing `service_mesh` can generally reach each other; host firewall/orchestrator network policies or a service mesh are needed for least-privilege east-west policy.
- Some application services and workers share the `data_plane` network to reach DB/broker/search. Database credentials and broker ACLs remain mandatory.
- Docker runtime validation was not possible when Docker CLI is unavailable. The overlay must be validated with the exact Compose version in staging before deployment.
- This phase does not activate mTLS or claim production readiness.

## Verification

Run `bash scripts/test-phase53-network-security.sh` and the full `bash scripts/qa-run.sh` suite. No production deployment was performed.
