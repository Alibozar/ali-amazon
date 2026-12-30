<?php
declare(strict_types=1);
namespace Alibozar\Checkout;
use Throwable;
final class Http {
  public function __construct(private CheckoutRepository $repo){}
  public function dispatch(): void {
    header('Content-Type: application/json; charset=utf-8');
    try {
      $method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
      if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'checkout']);return;}
      if($method==='POST'&&$path==='/v1/checkouts'){
        $buyer=(string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??'');$role=(string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??'');if($buyer===''){http_response_code(401);echo json_encode(['error'=>'authenticated_identity_required']);return;}if($role!=='buyer'){http_response_code(403);echo json_encode(['error'=>'buyer_role_required']);return;}$key=(string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
        $body=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);$authorization=(string)($_SERVER['HTTP_AUTHORIZATION']??'');
        http_response_code(202);echo json_encode($this->repo->start($buyer,$body,$key,$authorization),JSON_UNESCAPED_UNICODE);return;
      }
      if($method==='GET'&&preg_match('#^/v1/checkouts/([a-fA-F0-9-]+)$#',$path,$m)){$buyer=(string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??'');$role=(string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??'');if($buyer===''||$role!=='buyer')throw new \RuntimeException('buyer_identity_required');echo json_encode($this->repo->getForBuyer($m[1],$buyer));return;}
      if($method==='POST'&&preg_match('#^/v1/checkouts/([a-fA-F0-9-]+)/confirm$#',$path,$m)){ $buyer=(string)($_SERVER['HTTP_X_AUTHENTICATED_USER']??'');$role=(string)($_SERVER['HTTP_X_AUTHENTICATED_ROLE']??'');if($buyer===''||$role!=='buyer')throw new \RuntimeException('buyer_identity_required'); http_response_code(201); echo json_encode($this->repo->confirmOrder($m[1],$buyer),JSON_UNESCAPED_UNICODE); return;}
      http_response_code(404);echo json_encode(['error'=>'route_not_found']);
    }catch(Throwable $e){$message=$e->getMessage();$status=$message==='checkout_not_found'?404:($message==='checkout_owner_mismatch'?404:422);http_response_code($status);echo json_encode(['error'=>$status===404?'checkout_not_found':'checkout_failed']);}
  }
}
