<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use RuntimeException;

/** Central AMQP connection factory with opt-in, peer-verified mutual TLS. */
final class AmqpConnection
{
    public static function connect(string $prefix): AMQPStreamConnection
    {
        $prefix = strtoupper($prefix);
        $host = getenv($prefix.'_RABBITMQ_HOST') ?: 'rabbitmq';
        $port = (int)(getenv($prefix.'_RABBITMQ_PORT') ?: 5672);
        $user = getenv($prefix.'_RABBITMQ_USER') ?: 'wms';
        $password = getenv($prefix.'_RABBITMQ_PASSWORD') ?: '';
        $vhost = getenv($prefix.'_RABBITMQ_VHOST') ?: '/';
        $tls = filter_var(getenv($prefix.'_RABBITMQ_TLS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOL);
        $context = null;
        if ($tls) {
            $ca = getenv($prefix.'_RABBITMQ_CA_FILE') ?: '';
            $cert = getenv($prefix.'_RABBITMQ_CLIENT_CERT') ?: '';
            $key = getenv($prefix.'_RABBITMQ_CLIENT_KEY') ?: '';
            if ($ca === '' || $cert === '' || $key === '' || !is_readable($ca) || !is_readable($cert) || !is_readable($key)) {
                throw new RuntimeException('rabbitmq_mtls_material_missing_or_unreadable');
            }
            $context = stream_context_create(['ssl' => [
                'cafile' => $ca,
                'local_cert' => $cert,
                'local_pk' => $key,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'allow_self_signed' => false,
                'SNI_enabled' => true,
                'capture_peer_cert' => true,
            ]]);
            $port = (int)(getenv($prefix.'_RABBITMQ_TLS_PORT') ?: 5671);
        }
        return new AMQPStreamConnection(
            $host, $port, $user, $password, $vhost, false, 'AMQPLAIN', null,
            'en_US', 5.0, 10.0, $context, true, 30
        );
    }
}
