<?php
declare(strict_types=1);
namespace Alibozar\Wms;
use PDO; use Throwable;
use Alibozar\Internal\InternalServiceAuth;
final class Http {
    public function __construct(private PDO $db, private ReservationService $reservations) {}
    public function dispatch(): void {
        header('Content-Type: application/json'); $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        if ($method==='GET' && $path==='/health') { echo json_encode(['status'=>'ok','service'=>'wms']); return; }
        if ($method==='GET' && preg_match('#^/internal/v1/inventory/([A-Za-z0-9_-]+)/([A-Za-z0-9_-]+)$#',$path,$m)) {
            $expected=getenv('WMS_INTERNAL_SERVICE_TOKEN')?:'';
            if(!InternalServiceAuth::verify($expected,'checkout-service',$method,(string)$path,(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??''))){ $this->fail(401,'unauthorized'); return; }
            $q=$this->db->prepare('SELECT quantity_total,quantity_reserved FROM inventory_balances WHERE variant_id=? AND warehouse_id=?'); $q->execute([$m[1],$m[2]]); $r=$q->fetch();
            $total=(int)($r['quantity_total']??0);$reserved=(int)($r['quantity_reserved']??0);
            echo json_encode(['variant_id'=>$m[1],'warehouse_id'=>$m[2],'quantity_total'=>$total,'quantity_reserved'=>$reserved,'quantity_available'=>max(0,$total-$reserved),'available'=>$total-$reserved>0]); return;
        }
        if ($method==='GET' && preg_match('#^/internal/v1/inventory/([A-Za-z0-9_-]+)/warehouses$#',$path,$m)) {
            $expected=getenv('WMS_INTERNAL_SERVICE_TOKEN')?:'';
            if(!InternalServiceAuth::verify($expected,'checkout-service',$method,(string)$path,(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??''))){ $this->fail(401,'unauthorized'); return; }
            $q=$this->db->prepare('SELECT warehouse_id,quantity_total,quantity_reserved,(quantity_total-quantity_reserved) AS quantity_available FROM inventory_balances WHERE variant_id=? ORDER BY quantity_available DESC,warehouse_id');
            $q->execute([$m[1]]); $rows=$q->fetchAll();
            echo json_encode(['variant_id'=>$m[1],'warehouses'=>array_map(static fn($r)=>[
                'warehouse_id'=>$r['warehouse_id'],'quantity_total'=>(int)$r['quantity_total'],
                'quantity_reserved'=>(int)$r['quantity_reserved'],'quantity_available'=>(int)$r['quantity_available']],$rows)]); return;
        }
        try {
            if ($method==='POST' && $path==='/v1/reservations') {
                $key=$_SERVER['HTTP_IDEMPOTENCY_KEY']??''; if($key==='') { $this->fail(400,'idempotency_key_required'); return; }
                $b=json_decode(file_get_contents('php://input'),true)??[];
                foreach(['variant_id','warehouse_id','cart_ref','quantity'] as $f) if(!isset($b[$f])) { $this->fail(422,'missing_'.$f); return; }
                echo json_encode($this->reservations->reserve((string)$b['variant_id'],(string)$b['warehouse_id'],(int)$b['quantity'],(string)$b['cart_ref'],$key,(string)($b['strategy']??'FIFO'))); return;
            }
            if (preg_match('#^/v1/reservations/([A-Za-z0-9_-]+)$#',$path,$m) && $method==='GET') { $r=$this->reservations->get($m[1]); if(!$r) { $this->fail(404,'reservation_not_found'); return; } echo json_encode($r); return; }
            if (preg_match('#^/v1/reservations/([A-Za-z0-9_-]+)/release$#',$path,$m) && $method==='POST') { echo json_encode($this->reservations->release($m[1])); return; }
            if (preg_match('#^/v1/reservations/([A-Za-z0-9_-]+)/commit$#',$path,$m) && $method==='POST') { echo json_encode($this->reservations->commit($m[1])); return; }
            $this->fail(404,'route_not_found');
        } catch(Throwable $e) { $status=in_array($e->getMessage(),['insufficient_stock','insufficient_batch_stock','idempotency_key_conflict','reservation_not_active','reservation_expired','batch_stock_conflict','inventory_reserved_underflow'],true)?409:($e->getMessage()==='reservation_not_found'?404:422); $this->fail($status,$e->getMessage()); }
    }
    private function fail(int $status,string $error): void { http_response_code($status); echo json_encode(['error'=>$error]); }
}
