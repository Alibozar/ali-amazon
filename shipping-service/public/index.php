<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/ShippingService.php';
header('Content-Type: application/json; charset=utf-8');
try{
 $s=new ShippingService();$method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
 if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'shipping']);exit;}
 $c=$s->claims();$body=json_decode(file_get_contents('php://input'),true)??[];
 if($method==='GET'&&$path==='/v1/shipping/methods')$r=$s->methods();
 elseif($method==='POST'&&$path==='/v1/shipping/quotes')$r=$s->quote($body);
 elseif($method==='POST'&&$path==='/v1/shipping/deliveries'){$r=$s->create($c,$body);http_response_code(201);}
 elseif($method==='GET'&&$path==='/v1/shipping/deliveries/mine')$r=$s->mine($c);
 elseif($method==='GET'&&preg_match('#^/v1/shipping/tracking/([A-Za-z0-9]+)$#',$path,$m))$r=$s->track($m[1]);
 elseif($method==='GET'&&$path==='/v1/admin/shipping/deliveries')$r=$s->adminList($c);
 elseif($method==='POST'&&$path==='/v1/admin/shipping/couriers'){$r=$s->createCourier($c,$body);http_response_code(201);}
 elseif($method==='POST'&&preg_match('#^/v1/admin/shipping/deliveries/([0-9a-f-]+)/assign$#i',$path,$m))$r=$s->assign($c,$m[1],$body);
 elseif($method==='POST'&&preg_match('#^/v1/shipping/deliveries/([0-9a-f-]+)/status$#i',$path,$m))$r=$s->status($c,$m[1],$body);
 else{http_response_code(404);$r=['error'=>'route_not_found'];}
 echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){$status=$e instanceof DomainException?422:($e->getMessage()==='unauthorized'?401:500);http_response_code($status);echo json_encode(['error'=>$e->getMessage()]);}
