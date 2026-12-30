<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/AnalyticsService.php';
header('Content-Type: application/json; charset=utf-8');
try{
 $s=new AnalyticsService();$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);$method=$_SERVER['REQUEST_METHOD']??'GET';
 if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'analytics']);exit;}
 $c=$s->claims();$b=json_decode(file_get_contents('php://input'),true)??[];
 $from=(string)($_GET['from']??gmdate('Y-m-01'));$to=(string)($_GET['to']??gmdate('Y-m-d'));
 if($method==='POST'&&$path==='/v1/admin/analytics/events'){$r=$s->ingest($b);http_response_code($r['status']==='accepted'?202:200);}
 elseif($method==='GET'&&$path==='/v1/admin/analytics/dashboard')$r=$s->dashboard($from,$to);
 elseif($method==='GET'&&$path==='/v1/admin/analytics/sales')$r=$s->sales($from,$to);
 elseif($method==='GET'&&$path==='/v1/admin/analytics/sellers')$r=$s->topSellers($from,$to);
 elseif($method==='GET'&&$path==='/v1/admin/analytics/products')$r=$s->topProducts($from,$to);
 elseif($method==='GET'&&$path==='/v1/admin/analytics/customers')$r=$s->customers($from,$to);
 elseif($method==='GET'&&$path==='/v1/admin/analytics/ingestion-failures')$r=$s->failures();
 else{http_response_code(404);$r=['error'=>'route_not_found'];}
 echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
}catch(Throwable $e){$status=$e instanceof DomainException?403:($e->getMessage()==='unauthorized'?401:500);http_response_code($status);echo json_encode(['error'=>$e->getMessage()]);}
