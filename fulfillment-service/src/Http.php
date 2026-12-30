<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use Throwable;
final class Http {
    public function __construct(private FulfillmentService $service, private WarehouseOpsService $warehouseOps, private WarehouseStaffService $staff) {}
    public function dispatch(): void {
        header('Content-Type: application/json; charset=utf-8');
        $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        try {
            if($method==='GET' && $path==='/health') { echo json_encode(['status'=>'ok','service'=>'fulfillment']); return; }
            if($method==='GET' && $path==='/v1/fulfillments/pending') { echo json_encode($this->service->pending()); return; }
            if($method==='POST' && $path==='/v1/fulfillments/warehouse/staff') { $body=json_decode(file_get_contents('php://input'),true)??[]; http_response_code(201); echo json_encode($this->staff->createStaff($body)); return; }
            if($method==='GET' && $path==='/v1/fulfillments/warehouse/staff') { echo json_encode($this->staff->listStaff((string)($_GET['warehouse_id']??''))); return; }
            if($method==='PATCH' && preg_match('#^/v1/fulfillments/warehouse/staff/([A-Za-z0-9-]+)/status$#',$path,$m)) { $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->staff->updateStaffStatus($m[1],(string)($body['status']??''))); return; }
            if($method==='POST' && preg_match('#^/v1/fulfillments/warehouse/picking-tasks/([A-Za-z0-9-]+)/assign$#',$path,$m)) { $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->staff->assignTask($m[1],(string)($body['staff_id']??''))); return; }
            if($method==='GET' && $path==='/v1/fulfillments/warehouse/task-queue') { echo json_encode($this->staff->queue((string)($_GET['warehouse_id']??''))); return; }
            if($method==='GET' && $path==='/v1/fulfillments/warehouse/dashboard') { echo json_encode($this->staff->dashboard((string)($_GET['warehouse_id']??''))); return; }
            if($method==='POST' && $path==='/v1/fulfillments') {
                $body=json_decode(file_get_contents('php://input'),true);
                if(!is_array($body)) { $this->fail(400,'invalid_json_body'); return; }
                http_response_code(201); echo json_encode($this->service->create($body,$_SERVER['HTTP_IDEMPOTENCY_KEY']??'')); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/orders/([A-Za-z0-9-]+)/split-shipments$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true);
                if(!is_array($body) || !is_array($body['shipments']??null)) { $this->fail(400,'shipments_array_required'); return; }
                echo json_encode($this->service->createSplitShipments($m[1],$body['shipments'])); return;
            }
            if($method==='GET' && preg_match('#^/v1/fulfillments/orders/([A-Za-z0-9-]+)/shipments$#',$path,$m)) {
                $ful=$this->service->get($m[1]); echo json_encode(['fulfillment_id'=>$ful['id'],'shipments'=>$ful['shipments']]); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/shipments/([A-Za-z0-9-]+)/picking-tasks$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[]; http_response_code(201); echo json_encode($this->warehouseOps->createPickingTask($m[1],(string)($body['assigned_to']??''))); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/picking-tasks/([A-Za-z0-9-]+)/start$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->warehouseOps->startPicking($m[1],(string)($body['worker_id']??''))); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/picking-tasks/([A-Za-z0-9-]+)/scan$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->warehouseOps->scanPick($m[1],(string)($body['barcode']??''),(int)($body['quantity']??0),(string)($body['worker_id']??''))); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/picking-tasks/([A-Za-z0-9-]+)/complete$#',$path,$m)) { $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->warehouseOps->completePicking($m[1],(string)($body['worker_id']??''))); return; }
            if($method==='POST' && preg_match('#^/v1/fulfillments/shipments/([A-Za-z0-9-]+)/packages$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[]; http_response_code(201); echo json_encode($this->warehouseOps->createPackage($m[1],$body)); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/packages/([A-Za-z0-9-]+)/scan$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[]; echo json_encode($this->warehouseOps->scanPack($m[1],(string)($body['barcode']??''),(int)($body['quantity']??0),(string)($body['worker_id']??''))); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/shipments/([A-Za-z0-9-]+)/packing/complete$#',$path,$m)) { echo json_encode($this->warehouseOps->completePacking($m[1])); return; }
            if($method==='GET' && preg_match('#^/v1/fulfillments/orders/([A-Za-z0-9-]+)$#',$path,$m)) {
                echo json_encode($this->service->get($m[1])); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/orders/([A-Za-z0-9-]+)/status$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[];
                echo json_encode($this->service->transition($m[1],(string)($body['status']??''),(string)($body['note']??''))); return;
            }
            if($method==='POST' && preg_match('#^/v1/fulfillments/orders/([A-Za-z0-9-]+)/tracking$#',$path,$m)) {
                $body=json_decode(file_get_contents('php://input'),true)??[];
                echo json_encode($this->service->addTracking($m[1],(string)($body['carrier_code']??''),(string)($body['tracking_number']??''))); return;
            }
            $this->fail(404,'route_not_found');
        } catch(Throwable $e) {
            $status=in_array($e->getMessage(),['fulfillment_not_found','shipment_not_found','picking_task_not_found','warehouse_staff_not_found'],true)?404:($e instanceof \PDOException?500:422);
            $this->fail($status,$e->getMessage());
        }
    }
    private function fail(int $status,string $error): void { http_response_code($status); echo json_encode(['error'=>$error]); }
}
