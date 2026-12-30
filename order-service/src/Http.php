<?php
declare(strict_types=1);
namespace Alibozar\Order;
use Alibozar\Internal\InternalServiceAuth;
use Throwable;
final class Http {
    public function __construct(private OrderService $orders) {}
    public function dispatch(): void {
        header('Content-Type: application/json; charset=utf-8');
        $method=$_SERVER['REQUEST_METHOD']??'GET';
        $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        try {
            if($method==='GET' && $path==='/health') { echo json_encode(['status'=>'ok','service'=>'order']); return; }
            if($method==='GET' && $path==='/v1/orders') {
                $userId=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));
                $role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));
                if($userId==='' || $role==='') { $this->fail(401,'authenticated_identity_required'); return; }
                echo json_encode($role==='admin' ? $this->orders->list($_GET) : $this->orders->listForCustomer($userId,$_GET)); return;
            }
            if($method==='POST' && $path==='/v1/internal/orders/from-checkout') {
                $expected=getenv('ORDER_INTERNAL_SERVICE_TOKEN')?:'';
                $rawBody=file_get_contents('php://input') ?: '';
                if(!InternalServiceAuth::verify($expected,'checkout-service',$method,(string)$path,(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??''),null,$rawBody)) { $this->fail(401,'internal_service_unauthorized'); return; }
                $key=(string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
                $body=json_decode($rawBody,true);
                if(!is_array($body)) { $this->fail(400,'invalid_json_body'); return; }
                $result=$this->orders->create($body,$key); http_response_code(201); echo json_encode($result); return;
            }
            // Order creation is intentionally restricted to the signed Checkout-to-Order handoff above.
            // Do not expose a second unauthenticated order-creation path.
            if($method==='GET' && preg_match('#^/v1/orders/([A-Za-z0-9-]+)$#',$path,$m)) {
                $userId=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));
                $role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));
                if($userId==='' || $role==='') { $this->fail(401,'authenticated_identity_required'); return; }
                echo json_encode($role==='admin' ? $this->orders->get($m[1]) : $this->orders->getForCustomer($m[1],$userId)); return;
            }
            $this->fail(404,'route_not_found');
        } catch(Throwable $e) {
            $code=$e->getMessage()==='order_not_found'?404:($e instanceof \PDOException?500:422);
            $this->fail($code,$e->getMessage());
        }
    }
    private function fail(int $status,string $error): void { http_response_code($status); echo json_encode(['error'=>$error]); }
}
