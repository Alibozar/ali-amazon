<?php
declare(strict_types=1);require_once __DIR__.'/../src/PromotionService.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{$app=new PromotionService();$m=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';$b=json_decode(file_get_contents('php://input')?:'{}',true);if(!is_array($b))$b=[];
 if($m==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'promotion-service']);exit;}
 $c=$app->claims();$admin=($c['role']??'')==='admin';
 if($m==='GET'&&$path==='/v1/promotions/campaigns'){echo json_encode($app->activeCampaigns());exit;}
 if($m==='POST'&&$path==='/v1/promotions/coupons/validate'){echo json_encode($app->validateCoupon($c,$b));exit;}
 if(str_starts_with($path,'/v1/admin/promotions')){if(!$admin)throw new RuntimeException('forbidden');
  if($m==='GET'&&$path==='/v1/admin/promotions/campaigns'){echo json_encode($app->adminCampaigns());exit;}
  if($m==='GET'&&$path==='/v1/admin/promotions/coupons'){echo json_encode($app->adminCoupons());exit;}
  if($m==='POST'&&$path==='/v1/admin/promotions/campaigns'){http_response_code(201);echo json_encode($app->createCampaign($c,$b));exit;}
  if($m==='PATCH'&&preg_match('#^/v1/admin/promotions/campaigns/([a-f0-9-]+)/status$#i',$path,$x)){echo json_encode($app->setCampaignStatus($x[1],(string)($b['status']??'')));exit;}
  if($m==='POST'&&$path==='/v1/admin/promotions/coupons'){http_response_code(201);echo json_encode($app->createCoupon($b));exit;}
  if($m==='POST'&&$path==='/v1/admin/promotions/redemptions'){echo json_encode($app->redeem($c,$b));exit;}
 }
 http_response_code(404);echo json_encode(['error'=>'route_not_found']);
}catch(DomainException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
catch(RuntimeException $e){http_response_code($e->getMessage()==='forbidden'?403:401);echo json_encode(['error'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Promotion service error: '.$e->getMessage());http_response_code(500);echo json_encode(['error'=>'internal_server_error']);}
