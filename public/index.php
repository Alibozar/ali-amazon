<?php
declare(strict_types=1);
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/ReservationService.php';
require __DIR__ . '/../src/InternalServiceAuth.php';
require __DIR__ . '/../src/Http.php';

use Alibozar\Wms\Database;
use Alibozar\Wms\ReservationService;
use Alibozar\Wms\Http;

try {
    $db = Database::connect();
    $service = new ReservationService($db, (int)(getenv('WMS_RESERVATION_TTL_MINUTES') ?: 15));
    (new Http($db, $service))->dispatch();
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'service_unavailable']);
    error_log((string)$e);
}
