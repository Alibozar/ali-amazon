# Phase 49 — Centralized Monitoring, Logging & Alerting

## Components
- Prometheus: metrics collection and 15-second scrape interval.
- API Gateway internal metrics listener (`:9091/metrics`): request counters and recent latency sample summaries.
- Grafana: provisioned Prometheus/Loki datasources and ALIBOZAR overview dashboard.
- Loki + Promtail: Docker JSON log collection.
- node-exporter: host CPU/memory metrics.
- cAdvisor: container resource metrics.
- MySQL exporter: database metrics.
- RabbitMQ exporter: broker/queue metrics.
- Prometheus alert rules: Gateway down, elevated 5xx ratio, MySQL exporter down, RabbitMQ exporter down.

## Start locally
Use the same project directory and Compose project name as the application. Configure secrets in `.env` (do not commit it):
```dotenv
JWT_SECRET=replace_with_long_random_secret_at_least_32_chars
MYSQL_ROOT_PASSWORD=replace_with_mysql_root_password
RABBITMQ_DEFAULT_USER=wms
RABBITMQ_DEFAULT_PASS=replace_with_rabbitmq_password
GRAFANA_ADMIN_USER=admin
GRAFANA_ADMIN_PASSWORD=replace_with_long_unique_password
```
The base application Compose file currently uses its own development defaults for MySQL/RabbitMQ. Align the variables above with the actual configured service credentials before starting the monitoring overlay. Do not assume changing `.env` retroactively changes an existing database volume's root password.

```bash
docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml -f monitoring/docker-compose.monitoring.yml config
docker compose -f docker-compose.yml -f api-gateway/docker-compose.gateway.yml -f monitoring/docker-compose.monitoring.yml up -d
```

Local UIs:
- Grafana: http://127.0.0.1:3000
- Prometheus: http://127.0.0.1:9090

## Metrics and logs
- Gateway metrics: `http://api-gateway:9091/metrics` from the internal Compose network. The public API listener on port 8000 does not serve the metrics path.
- Prometheus scrapes Gateway, host, containers, MySQL and RabbitMQ exporters.
- Grafana dashboard: `ALIBOZAR Platform Overview`.
- Logs are shipped from Docker container JSON log files to Loki.

## Alerts
Prometheus alert rules are loaded from `monitoring/prometheus/alerts.yml`. This phase does not configure Alertmanager, email, Telegram or SMS delivery. Alerts are visible in Prometheus; notification routing must be configured separately with an approved destination.

## Security and operational limitations
- Grafana and Prometheus ports bind to localhost only by default; do not expose them publicly without TLS, authentication and network restrictions.
- Promtail reads Docker container log files. Treat logs as sensitive; avoid writing access tokens, passwords or personal data into logs.
- cAdvisor uses privileged mode and host mounts; review host-security implications before production use.
- Exporter images and versions should be pinned and scanned before production.
- RabbitMQ exporter credentials must match the actual RabbitMQ management user.
- The Gateway metrics listener is unauthenticated but is not published on the host; keep it on a trusted internal Compose network.
- The current Gateway request metrics are in-memory and reset on restart. Latency is exposed as a bounded recent-sample summary, not a full histogram.
- No live deployment or production configuration change was performed.
