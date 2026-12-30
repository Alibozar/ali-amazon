<?php
declare(strict_types=1);
namespace Alibozar\Pricing;
use Throwable;
final class Http {
  public function __construct(private PricingRepository $repo) {}
  public function dispatch(): void {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
      if ($method==='GET' && $path==='/health') { echo json_encode(['status'=>'ok','service'=>'pricing']); return; }
      if ($method==='POST' && $path==='/v1/prices') {
        $user=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??''));
        $role=trim((string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??''));
        if ($user==='') { http_response_code(401); echo json_encode(['error'=>'authenticated_identity_required']); return; }
        // Until seller-account ownership is resolved against Seller Service, only admins may mutate authoritative prices.
        if ($role!=='admin') { http_response_code(403); echo json_encode(['error'=>'price_management_forbidden']); return; }
        $body=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
        http_response_code(201); echo json_encode($this->repo->setPrice($body),JSON_UNESCAPED_UNICODE); return;
      }
      if ($method==='GET' && preg_match('#^/v1/prices/([a-fA-F0-9-]+)$#',$path,$m)) {
        $r=$this->repo->getPrice($m[1],isset($_GET['variant_id'])?(string)$_GET['variant_id']:null);
        if (!$r) { http_response_code(404); echo json_encode(['error'=>'active_price_not_found']); return; }
        echo json_encode($r); return;
      }
      if ($method==='GET' && $path==='/v1/quotes') {
        echo json_encode($this->repo->quote((string)($_GET['product_id']??''),(string)($_GET['seller_id']??''),isset($_GET['variant_id'])?(string)$_GET['variant_id']:null,isset($_GET['promo_code'])?(string)$_GET['promo_code']:null)); return;
      }
      http_response_code(404); echo json_encode(['error'=>'route_not_found']);
    } catch (Throwable $e) {
      http_response_code(422); echo json_encode(['error'=>'pricing_request_failed']);
    }
  }
}
