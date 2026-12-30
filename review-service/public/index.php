<?php
declare(strict_types=1);require_once __DIR__ . '/../src/ReviewService.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{$app=new ReviewService();$m=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';$b=json_decode(file_get_contents('php://input')?:'{}',true);if(!is_array($b))$b=[];
 if($m==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'review-service']);exit;}
 $c=$app->claims();$role=$c['role']??'buyer';$uid=(int)($c['sub']??0);
 if($m==='POST'&&$path==='/v1/reviews'){http_response_code(201);echo json_encode($app->create($c,$b));exit;}
 if($m==='GET'&&$path==='/v1/reviews/mine'){echo json_encode($app->mine($c));exit;}
 if($m==='GET'&&preg_match('#^/v1/products/([0-9]+)/reviews$#',$path,$x)){echo json_encode($app->listProduct((int)$x[1],(int)($_GET['page']??1)));exit;}
 if($m==='POST'&&preg_match('#^/v1/reviews/([a-f0-9-]+)/helpful$#i',$path,$x)){echo json_encode($app->vote($c,$x[1]));exit;}
 if($m==='GET'&&preg_match('#^/v1/sellers/([a-zA-Z0-9-]+)/rating$#',$path,$x)){echo json_encode($app->sellerRating($x[1]));exit;}
 if(str_starts_with($path,'/v1/admin/reviews')){if($role!=='admin')throw new RuntimeException('forbidden');
  if($m==='GET'&&$path==='/v1/admin/reviews'){echo json_encode($app->adminList((string)($_GET['status']??'pending')));exit;}
  if($m==='PATCH'&&preg_match('#^/v1/admin/reviews/([a-f0-9-]+)/moderation$#i',$path,$x)){echo json_encode($app->moderate($c,$x[1],$b));exit;}
 }
 http_response_code(404);echo json_encode(['error'=>'route_not_found']);
}catch(DomainException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
catch(RuntimeException $e){http_response_code($e->getMessage()==='forbidden'?403:401);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Review service error: '.$e->getMessage());http_response_code(500);echo json_encode(['error'=>'internal_server_error']);}
