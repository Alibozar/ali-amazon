<?php
declare(strict_types=1);
namespace Alibozar\Cart;
final class PricingClient {
  private string $base;
  public function __construct(?string $base=null){$this->base=rtrim($base?: (getenv('PRICING_SERVICE_URL')?:'http://pricing-api:8092'),'/');}
  public function quote(string $productId,?string $variantId): array {
    $q=http_build_query(['product_id'=>$productId,'variant_id'=>$variantId]);
    $ctx=stream_context_create(['http'=>['method'=>'GET','timeout'=>5,'ignore_errors'=>true]]);
    $raw=@file_get_contents($this->base.'/v1/quotes?'.$q,false,$ctx);
    if($raw===false) throw new \RuntimeException('pricing_service_unavailable');
    $status=0; foreach($http_response_header??[] as $h) if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];
    $data=json_decode($raw,true);
    if($status>=400||!is_array($data)) throw new \RuntimeException('pricing_quote_failed');
    return $data;
  }
}
