<?php
declare(strict_types=1);
require_once __DIR__.'/../src/FinanceService.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
 $app=new FinanceService();$method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
 $body=json_decode(file_get_contents('php://input')?:'{}',true);if(!is_array($body))$body=[];
 if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'seller-finance-service']);exit;}
 $c=$app->authenticate(bearerToken());
 if($method==='GET'&&$path==='/v1/finance/me'){echo json_encode($app->summary($c));exit;}
 if($method==='GET'&&$path==='/v1/finance/ledger'){echo json_encode($app->ledger($c,$_GET));exit;}
 if($method==='GET'&&$path==='/v1/finance/payouts'){echo json_encode($app->payouts($c,$_GET));exit;}
 if($method==='POST'&&$path==='/v1/finance/payouts'){http_response_code(201);echo json_encode($app->requestPayout($c,$body));exit;}
 if(($c['role']??'')!=='admin')throw new RuntimeException('forbidden',403);
 if($method==='POST'&&$path==='/v1/admin/finance/sales'){http_response_code(201);echo json_encode($app->recordSale($body));exit;}
 if($method==='POST'&&$path==='/v1/admin/finance/commission-policies'){http_response_code(201);echo json_encode($app->setPolicy($body));exit;}
 if($method==='GET'&&$path==='/v1/admin/finance/commission-policies'){echo json_encode($app->policies());exit;}
 if(preg_match('#^/v1/admin/finance/payouts/([0-9]+)/settle$#',$path,$m)&&$method==='POST'){echo json_encode($app->settlePayout((int)$m[1],$c,$body));exit;}
 if($method==='GET'&&$path==='/v1/admin/finance/report'){echo json_encode($app->report($_GET));exit;}
 http_response_code(404);echo json_encode(['error'=>'route_not_found']);
}catch(DomainException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
 catch(RuntimeException $e){$code=$e->getCode();http_response_code($code>=400&&$code<=599?$code:401);echo json_encode(['error'=>$e->getMessage()]);}
 catch(Throwable $e){error_log('Finance service: '.$e->getMessage());http_response_code(500);echo json_encode(['error'=>'internal_server_error']);}
function bearerToken():string{$h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\\s+(\\S+)$/i',$h,$m))throw new RuntimeException('unauthorized',401);return $m[1];}
