<?php
declare(strict_types=1);
namespace Alibozar\\Payment;
use Throwable;
final class Http {
    public function __construct(private PaymentService $payments) {}
    public function dispatch(): void {
        header('Content-Type: application/json; charset=utf-8');
        $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        try {
            if($method==='GET' && $path==='/health') { echo json_encode(['status'=>'ok','service'=>'payment']); return; }
            if($method==='POST' && $path==='/v1/payment-intents') {
                $userId=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));
                $role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));
                if($userId==='' || $role==='') { $this->fail(401,'authenticated_identity_required'); return; }
                if($role!=='buyer') { $this->fail(403,'buyer_role_required'); return; }
                $body=json_decode(file_get_contents('php://input'),true);
                if(!is_array($body)) { $this->fail(400,'invalid_json_body'); return; }
                $requestedCustomer=trim((string)($body['customer_id']??''));
                if($requestedCustomer!=='' && !hash_equals($userId,$requestedCustomer)) {
                    $this->fail(403,'payment_customer_mismatch'); return;
                }
                // The customer identity is derived from the Gateway-validated JWT, never from client input.
                $body['customer_id']=$userId;
                $result=$this->payments->createIntent($body,$_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
                http_response_code(201); echo json_encode($result); return;
            }
            if($method==='GET' && preg_match('#^/v1/payment-intents/([A-Za-z0-9-]+)$#',$path,$m)) {
                $userId=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));
                $role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));
                if($userId==='' || $role==='') { $this->fail(401,'authenticated_identity_required'); return; }
                $payment=$this->payments->get($m[1]);
                if($role!=='admin' && !hash_equals((string)$payment['customer_id'],$userId)) {
                    $this->fail(404,'payment_not_found'); return;
                }
                echo json_encode($payment); return;
            }
            $this->fail(404,'route_not_found');
        } catch(Throwable $e) {
            $status=$e->getMessage()==='payment_not_found'?404:($e instanceof \\PDOException?500:422);
            $this->fail($status,$e->getMessage());
        }
    }
    private function fail(int $status,string $error): void { http_response_code($status); echo json_encode(['error'=>$error]); }
}
