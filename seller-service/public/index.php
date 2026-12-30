<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SellerService.php';
require_once __DIR__.'/../src/InternalServiceAuth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
  $app=new SellerService();
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
  $body=json_decode(file_get_contents('php://input')?:'{}',true);
  if(!is_array($body)) $body=[];
  if($method==='GET' && $path==='/health'){echo json_encode(['status'=>'ok','service'=>'seller-service']);exit;}
  if($method==='GET' && preg_match('#^/internal/v1/sellers/by-user/([0-9]+)$#',$path,$m)){
    $raw=file_get_contents('php://input')?:'';
    if(!SellerInternalServiceAuth::verify(getenv('SELLER_INTERNAL_SERVICE_TOKEN')?:'','catalog-service',$method,$path,$raw)){http_response_code(401);echo json_encode(['error'=>'unauthorized']);exit;}
    echo json_encode($app->approvedSellerForUser((int)$m[1]));exit;
  }
  if($method==='GET' && preg_match('#^/internal/v1/sellers/by-id/([0-9]+)$#',$path,$m)){
    $raw=file_get_contents('php://input')?:'';
    if(!SellerInternalServiceAuth::verify(getenv('SELLER_INTERNAL_SERVICE_TOKEN')?:'','catalog-service',$method,$path,$raw)){http_response_code(401);echo json_encode(['error'=>'unauthorized']);exit;}
    echo json_encode($app->approvedSellerById((int)$m[1]));exit;
  }
  $claims=$app->authenticate(bearerToken());
  if($method==='POST' && $path==='/v1/sellers/applications'){http_response_code(201);echo json_encode($app->apply($claims,$body));exit;}
  if($method==='GET' && $path==='/v1/sellers/me'){echo json_encode($app->myApplication($claims));exit;}
  if($method==='GET' && $path==='/v1/admin/seller-applications'){
    requireAdmin($claims); echo json_encode($app->listApplications($_GET));exit;
  }
  if(preg_match('#^/v1/admin/seller-applications/([0-9]+)$#',$path,$m) && $method==='PATCH'){
    requireAdmin($claims); echo json_encode($app->review((int)$m[1],$claims,$body));exit;
  }
  if($method==='GET' && $path==='/v1/sellers/directory'){echo json_encode($app->directory($_GET));exit;}
  http_response_code(404);echo json_encode(['error'=>'route_not_found']);
} catch(DomainException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
  catch(RuntimeException $e){$code=$e->getCode();http_response_code($code>=400&&$code<=599?$code:401);echo json_encode(['error'=>$e->getMessage()]);}
  catch(Throwable $e){error_log('Seller service: '.$e->getMessage());http_response_code(500);echo json_encode(['error'=>'internal_server_error']);}
function bearerToken():string{$h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\\s+(\\S+)$/i',$h,$m))throw new RuntimeException('unauthorized',401);return $m[1];}
function requireAdmin(array $c):void{if(($c['role']??'')!=='admin')throw new RuntimeException('forbidden',403);}
