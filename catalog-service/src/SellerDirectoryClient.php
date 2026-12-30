<?php
declare(strict_types=1);
namespace Alibozar\Catalog;

use RuntimeException;

final class SellerDirectoryClient {
 public function approvedSellerForUser(string $userId): array {
  if(!ctype_digit($userId)||$userId==='0')throw new RuntimeException('invalid_authenticated_user');
  return $this->get('/internal/v1/sellers/by-user/'.rawurlencode($userId));
 }
 public function approvedSellerById(string $sellerId): array {
  if(!ctype_digit($sellerId)||$sellerId==='0')throw new RuntimeException('invalid_seller_id');
  return $this->get('/internal/v1/sellers/by-id/'.rawurlencode($sellerId));
 }
 private function get(string $path):array {
  $token=getenv('SELLER_INTERNAL_SERVICE_TOKEN')?:'';
  if(strlen($token)<32)throw new RuntimeException('seller_internal_auth_not_configured');
  $timestamp=(string)time();$caller='catalog-service';$nonce=bin2hex(random_bytes(24));$digest=hash('sha256','');
  $canonical="GET\n".$path."\n".$timestamp."\n".$caller."\n".$nonce."\n".$digest;
  $signature=hash_hmac('sha256',$canonical,$token);
  $base=rtrim(getenv('SELLER_SERVICE_URL')?:'http://seller-api:8096','/');
  $headers="X-Internal-Service-Name: {$caller}\r\nX-Internal-Service-Timestamp: {$timestamp}\r\nX-Internal-Service-Nonce: {$nonce}\r\nX-Internal-Service-Body-SHA256: {$digest}\r\nX-Internal-Service-Signature: {$signature}\r\nAccept: application/json\r\n";
  $ctx=stream_context_create(['http'=>['method'=>'GET','header'=>$headers,'timeout'=>5,'ignore_errors'=>true]]);
  $raw=@file_get_contents($base.$path,false,$ctx);
  $status=0;foreach(($http_response_header??[]) as $line){if(preg_match('#^HTTP/\S+\s+(\d+)#',$line,$m)){$status=(int)$m[1];break;}}
  if($raw===false||$status!==200)throw new RuntimeException('seller_verification_unavailable');
  $data=json_decode($raw,true);if(!is_array($data)||($data['status']??'')!=='approved'||!isset($data['seller_id']))throw new RuntimeException('approved_seller_required');
  return $data;
 }
}
