<?php
declare(strict_types=1);
namespace Alibozar\Catalog;
use Alibozar\Internal\InternalServiceAuth;
use Throwable;
final class Http {
 public function __construct(private CatalogService $service,private SellerDirectoryClient $sellers) {}
 public function dispatch():void {
  header('Content-Type: application/json; charset=utf-8');$method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
  try {
   if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'catalog']);return;}
   if($method==='POST'&&$path==='/v1/products'){$user=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));$role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));if($user===''){$this->fail(401,'authenticated_identity_required');return;}if(!in_array($role,['seller','admin'],true)){$this->fail(403,'product_management_forbidden');return;}$body=json_decode(file_get_contents('php://input'),true);if(!is_array($body)){$this->fail(400,'invalid_json_body');return;}try{$seller=$role==='seller'?$this->sellers->approvedSellerForUser($user):$this->sellers->approvedSellerById((string)($body['seller_id']??''));$body['seller_id']=$seller['seller_id'];}catch(\\Throwable $e){$this->fail(403,'approved_seller_required');return;}http_response_code(201);echo json_encode($this->service->createProduct($body,$_SERVER['HTTP_IDEMPOTENCY_KEY']??''));return;}
   if($method==='GET'&&preg_match('#^/internal/v1/variants/(\d+)$#',$path,$m)){ $expected=getenv('CATALOG_INTERNAL_SERVICE_TOKEN')?:''; if(!InternalServiceAuth::verify($expected,'checkout-service',$method,(string)$path,(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??''))){$this->fail(401,'unauthorized');return;} echo json_encode(['variant'=>$this->service->getVariantForCheckout((int)$m[1])]);return;}
   if($method==='GET'&&$path==='/v1/products'){echo json_encode($this->service->listProducts($_GET));return;}
   if($method==='GET'&&preg_match('#^/v1/products/([A-Za-z0-9-]+)$#',$path,$m)){echo json_encode($this->service->getProduct($m[1]));return;}
   if($method==='PATCH'&&preg_match('#^/v1/products/([A-Za-z0-9-]+)/status$#',$path,$m)){$user=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));$role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));if($user===''){$this->fail(401,'authenticated_identity_required');return;}if($role!=='admin'){$this->fail(403,'product_status_management_forbidden');return;}$body=json_decode(file_get_contents('php://input'),true)??[];echo json_encode($this->service->updateStatus($m[1],(string)($body['status']??'')));return;}
   $this->fail(404,'route_not_found');
  }catch(Throwable $e){$s=$e->getMessage()==='product_not_found'?404:($e instanceof \PDOException?409:422);$this->fail($s,$s===404?'product_not_found':'catalog_request_failed');}
 }
 private function fail(int $s,string $e):void{http_response_code($s);echo json_encode(['error'=>$e]);}
}
