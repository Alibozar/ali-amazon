<?php
declare(strict_types=1);require_once __DIR__.'/../src/ReturnsService.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{$app=new ReturnsService();$m=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';$b=json_decode(file_get_contents('php://input')?:'{}',true);if(!is_array($b))$b=[];
 if($m==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'returns-service']);exit;}
 $c=$app->claims();$admin=($c['role']??'')==='admin';
 if($m==='POST'&&$path==='/v1/returns'){http_response_code(201);echo json_encode($app->create($c,$b));exit;}
 if($m==='GET'&&$path==='/v1/returns/mine'){echo json_encode($app->mine($c));exit;}
 if($m==='GET'&&preg_match('#^/v1/returns/([a-f0-9-]+)$#i',$path,$x)){echo json_encode($app->getMine($c,$x[1]));exit;}
 if(str_starts_with($path,'/v1/admin/returns')){if(!$admin)throw new RuntimeException('forbidden');
  if($m==='GET'&&$path==='/v1/admin/returns'){echo json_encode($app->adminList((string)($_GET['status']??'all')));exit;}
  if($m==='PATCH'&&preg_match('#^/v1/admin/returns/([a-f0-9-]+)/status$#i',$path,$x)){echo json_encode($app->transition($c,$x[1],$b));exit;}
  if($m==='POST'&&preg_match('#^/v1/admin/returns/([a-f0-9-]+)/refunds$#i',$path,$x)){http_response_code(201);echo json_encode($app->createRefund($c,$x[1],$b));exit;}
 }
 if(str_starts_with($path,'/v1/admin/refunds')){if(!$admin)throw new RuntimeException('forbidden');
  if($m==='PATCH'&&preg_match('#^/v1/admin/refunds/([a-f0-9-]+)/status$#i',$path,$x)){echo json_encode($app->updateRefund($c,$x[1],$b));exit;}
 }
 http_response_code(404);echo json_encode(['error'=>'route_not_found']);
}catch(DomainException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
catch(RuntimeException $e){http_response_code($e->getMessage()==='forbidden'?403:401);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Returns service error: '.$e->getMessage());http_response_code(500);echo json_encode(['error'=>'internal_server_error']);}
