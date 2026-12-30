<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use PDO;
final class Database {
    public static function connect(): PDO {
        $host = getenv('FULFILLMENT_DB_HOST') ?: '127.0.0.1';
        $port = getenv('FULFILLMENT_DB_PORT') ?: '3306';
        $name = getenv('FULFILLMENT_DB_NAME') ?: 'alibozar_fulfillment';
        $user = getenv('FULFILLMENT_DB_USER') ?: 'root';
        $pass = getenv('FULFILLMENT_DB_PASSWORD') ?: '';
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        $sslEnabled = filter_var(getenv('FULFILLMENT_DB_SSL_ENABLED') ?: getenv('DB_SSL_ENABLED') ?: 'false', FILTER_VALIDATE_BOOLEAN);
        if ($sslEnabled) {
            $ca = getenv('FULFILLMENT_DB_SSL_CA') ?: getenv('DB_SSL_CA') ?: '/run/alibozar-db-mtls/ca.crt';
            $cert = getenv('FULFILLMENT_DB_SSL_CERT') ?: getenv('DB_SSL_CERT') ?: '';
            $key = getenv('FULFILLMENT_DB_SSL_KEY') ?: getenv('DB_SSL_KEY') ?: '';
            if (!is_readable($ca) || $cert === '' || $key === '' || !is_readable($cert) || !is_readable($key)) {
                throw new \RuntimeException('MySQL TLS is enabled but CA/client certificate/private key is unavailable');
            }
            foreach (['PDO::MYSQL_ATTR_SSL_CA' => $ca, 'PDO::MYSQL_ATTR_SSL_CERT' => $cert, 'PDO::MYSQL_ATTR_SSL_KEY' => $key] as $attribute => $path) {
                if (!defined($attribute)) { throw new \RuntimeException('pdo_mysql SSL attributes are unavailable'); }
                $options[constant($attribute)] = $path;
            }
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = true;
            }
        }
        return new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, $options);
    }
}
