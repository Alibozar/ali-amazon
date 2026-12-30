<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Saga\Database; use Alibozar\Saga\StatusApi;
header('Content-Type: application/json; charset=utf-8');
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET' && ($_SERVER['REQUEST_URI']??'')==='/health') {
    echo json_encode(['status'=>'ok','service'=>'saga-orchestrator']); exit;
}
if(preg_match('#^/v1/sagas/orders/([A-Za-z0-9-]+)$#',parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH),$m)) {
    $s=(new StatusApi(Database::connect()))->get($m[1]);
    if(!$s) http_response_code(404);
    echo json_encode($s??['error'=>'saga_not_found']); exit;
}
http_response_code(404); echo json_encode(['error'=>'route_not_found']);
