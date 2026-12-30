<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Identity.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    $app = new Identity();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $body = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($body)) $body = [];

    if ($method === 'GET' && $path === '/health') {
        echo json_encode(['status'=>'ok','service'=>'identity-service']); exit;
    }
    if ($method === 'POST' && $path === '/v1/auth/register') {
        http_response_code(201); echo json_encode($app->register($body)); exit;
    }
    if ($method === 'POST' && $path === '/v1/auth/login') {
        echo json_encode($app->login($body)); exit;
    }
    if ($method === 'POST' && $path === '/v1/auth/refresh') {
        echo json_encode($app->refresh($body)); exit;
    }
    if ($method === 'POST' && $path === '/v1/auth/logout') {
        $app->logout($body); echo json_encode(['status'=>'logged_out']); exit;
    }
    if ($method === 'GET' && $path === '/v1/auth/me') {
        $token = bearerToken();
        echo json_encode($app->me($token)); exit;
    }
    http_response_code(404); echo json_encode(['error'=>'route_not_found']);
} catch (DomainException $e) {
    http_response_code(400); echo json_encode(['error'=>$e->getMessage()]);
} catch (RuntimeException $e) {
    http_response_code(401); echo json_encode(['error'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Identity service error: '.$e->getMessage());
    http_response_code(500); echo json_encode(['error'=>'internal_server_error']);
}
function bearerToken(): string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(\S+)$/i', $h, $m)) throw new RuntimeException('unauthorized');
    return $m[1];
}
