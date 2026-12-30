#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
python3 - "$ROOT" <<'PY'
import sys, yaml
from pathlib import Path
root=Path(sys.argv[1])
overlay=yaml.safe_load((root/'docker-compose.rabbitmq-mtls.yml').read_text())['services']
assert 'rabbitmq' in overlay
broker=(root/'monitoring/rabbitmq/rabbitmq-mtls.conf').read_text()
for required in ['listeners.tcp = none','listeners.ssl.default = 5671','ssl_options.verify = verify_peer','ssl_options.fail_if_no_peer_cert = true','ssl_options.versions.1 = tlsv1.3']:
    assert required in broker, required
for service in ['order-api','order-outbox-publisher','order-lifecycle-consumer','payment-api','payment-outbox-publisher','payment-refund-consumer','saga-orchestrator-api','saga-event-consumer','saga-outbox-publisher','fulfillment-api','fulfillment-outbox-publisher']:
    cfg=overlay[service]['environment']
    prefix={'order':'ORDER','payment':'PAYMENT','saga':'SAGA','fulfillment':'FULFILLMENT'}[service.split('-')[0]]
    assert cfg[prefix+'_RABBITMQ_TLS_ENABLED']=='true'
    assert cfg[prefix+'_RABBITMQ_TLS_PORT']=='5671'
    assert cfg[prefix+'_RABBITMQ_CA_FILE']=='/run/alibozar-mtls/ca.crt'
    assert cfg[prefix+'_RABBITMQ_CLIENT_CERT'].endswith('/tls.crt')
    assert cfg[prefix+'_RABBITMQ_CLIENT_KEY'].endswith('/tls.key')
    mounts=' '.join(overlay[service]['volumes'])
    assert ':ro' in mounts and '/client:ro' in mounts
for folder in ['order-service','payment-service','saga-orchestrator','fulfillment-service']:
    helper=(root/folder/'src/AmqpConnection.php').read_text()
    for needle in ['verify_peer','verify_peer_name','allow_self_signed','local_cert','local_pk','peer_name']:
        assert needle in helper, (folder,needle)
    for file in (root/folder/'src').glob('*.php'):
        data=file.read_text(errors='ignore')
        if file.name != 'AmqpConnection.php' and 'new AMQPStreamConnection' in data:
            raise AssertionError(f'raw AMQP connection bypass remains: {file}')
print('Phase 59 RabbitMQ mTLS structural checks: PASS')
PY
for file in order-service/src/AmqpConnection.php payment-service/src/AmqpConnection.php saga-orchestrator/src/AmqpConnection.php fulfillment-service/src/AmqpConnection.php; do php -l "$ROOT/$file" >/dev/null; done
bash -n "$ROOT/scripts/issue-rabbitmq-mtls-certs.sh"
