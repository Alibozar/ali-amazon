<?php
declare(strict_types=1);
namespace Alibozar\Cart;
use Throwable;
final class Http {
  public function __construct(private CartRepository $repo){}
  public function dispatch(): void {
    header('Content-Type: application/json; charset=utf-8');
    try{
      $type=(string)($_SERVER['HTTP_X_CART_OWNER_TYPE']??'GUEST');$id=(string)($_SERVER['HTTP_X_CART_OWNER_ID']??'');
      if($id===''){$id=(string)($_COOKIE['cart_guest_id']??'');if($id===''){$id=bin2hex(random_bytes(16));setcookie('cart_guest_id',$id,['httponly'=>true,'samesite'=>'Lax','secure'=>(!empty($_SERVER['HTTPS'])),'path'=>'/','max_age'=>2592000]);}}
      $method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
      if($method==='GET'&&$path==='/health'){echo json_encode(['status'=>'ok','service'=>'cart']);return;}
      if($method==='GET'&&$path==='/v1/cart'){echo json_encode($this->repo->get($type,$id));return;}
      if($method==='POST'&&$path==='/v1/cart/items'){$b=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);http_response_code(201);echo json_encode($this->repo->add($type,$id,$b));return;}
      if($method==='GET'&&$path==='/v1/cart/quote'){echo json_encode($this->repo->quote($type,$id));return;}
      if($method==='PATCH'&&preg_match('#^/v1/cart/items/(\d+)$#',$path,$m)){$b=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);echo json_encode($this->repo->update($type,$id,(int)$m[1],(int)($b['quantity']??0)));return;}
      if($method==='DELETE'&&preg_match('#^/v1/cart/items/(\d+)$#',$path,$m)){echo json_encode($this->repo->remove($type,$id,(int)$m[1]));return;}
      http_response_code(404);echo json_encode(['error'=>'route_not_found']);
    }catch(Throwable $e){http_response_code(422);echo json_encode(['error'=>'cart_request_failed','detail'=>$e->getMessage()]);}
  }
}
