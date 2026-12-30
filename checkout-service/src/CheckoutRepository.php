<?php
declare(strict_types=1);
namespace Alibozar\Checkout;
use PDO;
use RuntimeException;
final class CheckoutRepository {
  public function __construct(private PDO $db,private HttpClient $http){}
  public function start(string $buyerId,array $input,string $key,string $authorization=''): array {
    if($buyerId===''||strlen($buyerId)>128)throw new RuntimeException('invalid_buyer');
    if($key===''||strlen($key)>128)throw new RuntimeException('idempotency_key_required');
    $cartId=(string)($input['cart_id']??'');if($cartId==='')throw new RuntimeException('cart_id_required');
    $addressId=(int)($input['customer_address_id']??0);if($addressId<1||!ctype_digit($buyerId))throw new RuntimeException('customer_address_id_and_numeric_buyer_required');
    $method=trim((string)($input['shipping_method']??''));if($method==='')throw new RuntimeException('shipping_method_required');
    $canonical=['cart_id'=>$cartId,'customer_address_id'=>$addressId,'shipping_method'=>$method];
    $hash=hash('sha256',json_encode($canonical,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $q=$this->db->prepare('SELECT * FROM checkout_sessions WHERE buyer_id=? AND idempotency_key=?');$q->execute([$buyerId,$key]);$existing=$q->fetch();
    if($existing){if(!hash_equals($existing['request_hash'],$hash))throw new RuntimeException('idempotency_key_payload_conflict');return $this->get($existing['id']);}
    $id=self::uuid();
    $this->db->prepare("INSERT INTO checkout_sessions(id,cart_id,buyer_id,idempotency_key,request_hash,status) VALUES(?,?,?,?,?,'STARTED')")->execute([$id,$cartId,$buyerId,$key,$hash]);
    try {
      // Cart ownership is verified by the Cart service in production; this scaffold forwards buyer identity as a header.
      $cart=$this->http->get((getenv('CART_SERVICE_URL')?:'http://cart-api:8093').'/v1/cart',['X-Cart-Owner-Type'=>'USER','X-Cart-Owner-Id'=>$buyerId]);
      if(($cart['id']??null)!==$cartId)throw new RuntimeException('cart_owner_or_id_mismatch');
      $items=$cart['items']??[];if(!$items)throw new RuntimeException('cart_empty');
      $internalToken=getenv('CUSTOMER_INTERNAL_SERVICE_TOKEN')?:'';if(strlen($internalToken)<32)throw new RuntimeException('customer_internal_token_not_configured');
      $customerBase=getenv('CUSTOMER_SERVICE_URL')?:'http://customer-api:8098';
      $addressResult=$this->http->get($customerBase.'/internal/customers/'.rawurlencode($buyerId).'/addresses/'.$addressId,['X-Internal-Service-Token'=>$internalToken]);
      $shipping=$addressResult['address']??null;if(!is_array($shipping))throw new RuntimeException('customer_address_not_found');
      foreach(['recipient_name','phone','region','city','street_address'] as $field)if(trim((string)($shipping[$field]??''))==='')throw new RuntimeException('customer_address_missing_'.$field);
      $subtotal=0.0;$weight=0.0;$lines=[];
      foreach($items as $item){
        $quote=$this->http->get((getenv('PRICING_SERVICE_URL')?:'http://pricing-api:8092').'/v1/quotes?'.http_build_query(['product_id'=>$item['product_id'],'seller_id'=>$item['seller_id'],'variant_id'=>$item['variant_id']??null]));
        $unit=(float)($quote['total_amount']??-1);if(!is_finite($unit)||$unit<0||strtoupper((string)($quote['currency']??''))!=='UZS')throw new RuntimeException('invalid_price_quote');
        $qty=(int)$item['quantity'];if($qty<1||$qty>999)throw new RuntimeException('invalid_cart_quantity');
        $variantId=(int)($item['variant_id']??0);if($variantId<1)throw new RuntimeException('catalog_variant_id_required');
        $catalogToken=getenv('CATALOG_INTERNAL_SERVICE_TOKEN')?:'';if(strlen($catalogToken)<32)throw new RuntimeException('catalog_internal_token_not_configured');
        $catalog=$this->http->get((getenv('CATALOG_SERVICE_URL')?:'http://catalog-api:8090').'/internal/v1/variants/'.$variantId,['X-Internal-Service-Token'=>$catalogToken]);
        $authoritative=$catalog['variant']??null;if(!is_array($authoritative))throw new RuntimeException('catalog_variant_resolution_failed');
        if((string)$authoritative['product_id']!==(string)$item['product_id'])throw new RuntimeException('cart_catalog_product_mismatch');
        if((string)$authoritative['seller_id']!==(string)$item['seller_id'])throw new RuntimeException('cart_catalog_seller_mismatch');
        $candidates=$authoritative['warehouse_candidates']??[]; if(!is_array($candidates)||!$candidates) throw new RuntimeException('catalog_variant_has_no_active_warehouses');
        $wmsToken=getenv('WMS_INTERNAL_SERVICE_TOKEN')?:'';if(strlen($wmsToken)<32)throw new RuntimeException('wms_internal_token_not_configured');
        $stock=$this->http->get((getenv('WMS_SERVICE_URL')?:'http://wms-api:8085').'/internal/v1/inventory/'.rawurlencode((string)$variantId).'/warehouses',['X-Internal-Service-Token'=>$wmsToken]);
        $stockByWarehouse=[]; foreach(($stock['warehouses']??[]) as $balance) $stockByWarehouse[(string)$balance['warehouse_id']]=(int)$balance['quantity_available'];
        $candidates=array_values(array_filter($candidates,static fn($c)=>isset($stockByWarehouse[(string)($c['warehouse_id']??'')])&&$stockByWarehouse[(string)$c['warehouse_id']]>0));
        usort($candidates,static function($a,$b)use($shipping,$stockByWarehouse){$aMatch=((!empty($a['region'])&&strcasecmp((string)$a['region'],(string)$shipping['region'])===0)?2:0)+((!empty($a['city'])&&strcasecmp((string)$a['city'],(string)$shipping['city'])===0)?1:0);$bMatch=((!empty($b['region'])&&strcasecmp((string)$b['region'],(string)$shipping['region'])===0)?2:0)+((!empty($b['city'])&&strcasecmp((string)$b['city'],(string)$shipping['city'])===0)?1:0);return ($bMatch<=>$aMatch)?:((int)($a['priority']??100)<=>(int)($b['priority']??100))?:($stockByWarehouse[(string)$b['warehouse_id']]<=>$stockByWarehouse[(string)$a['warehouse_id']]);});
        $aggregate=0; foreach($candidates as $candidate)$aggregate+=$stockByWarehouse[(string)$candidate['warehouse_id']];
        if($aggregate<$qty)throw new RuntimeException('insufficient_available_inventory_across_catalog_warehouses');
        $warehouseId=(string)$candidates[0]['warehouse_id']; $allowedWarehouses=array_values(array_map(static fn($c)=>(string)$c['warehouse_id'],$candidates));
        $weightGrams=$authoritative['weight_grams'];if($weightGrams===null)throw new RuntimeException('catalog_variant_weight_required');
        $itemWeight=((int)$weightGrams)/1000;if($itemWeight<0||$itemWeight>1000)throw new RuntimeException('invalid_catalog_item_weight');$weight+=$itemWeight*$qty;
        $line=round($unit*$qty,2);$subtotal+=$line;
        $lines[]=['product_id'=>$authoritative['product_id'],'variant_id'=>(string)$variantId,'seller_id'=>$authoritative['seller_id'],'quantity'=>$qty,'unit_amount'=>$unit,'line_total'=>$line,'price_version'=>$quote['price_version']??null,'warehouse_id'=>$warehouseId,'warehouse_candidates'=>$allowedWarehouses,'allocation_mode'=>'multi','product_name'=>$authoritative['product_name'],'sku'=>$authoritative['sku']];
      }
      // Shipping quotes are calculated by Shipping Service from its active server-side rate table.
      if($authorization===''||!preg_match('/^Bearer\s+\S+$/i',$authorization))throw new RuntimeException('buyer_authorization_required_for_shipping_quote');
      $quoteResult=$this->http->post((getenv('SHIPPING_SERVICE_URL')?:'http://shipping-api:8104').'/v1/shipping/quotes',['region'=>$shipping['region'],'city'=>$shipping['city'],'weight_kg'=>$weight,'subtotal'=>$subtotal],['Authorization'=>$authorization]);
      $quotes=$quoteResult['quotes']??[];$selected=null;foreach($quotes as $quote)if(($quote['method_code']??'')===$method){$selected=$quote;break;}
      if(!$selected)throw new RuntimeException('selected_shipping_method_unavailable_for_address');
      $shippingAmount=(float)($selected['fee']??-1);if(!is_finite($shippingAmount)||$shippingAmount<0)throw new RuntimeException('invalid_shipping_quote');$total=round($subtotal+$shippingAmount,2);
      $this->db->beginTransaction();
      $u=$this->db->prepare("UPDATE checkout_sessions SET status='AWAITING_ORDER',currency='UZS',subtotal=?,shipping_amount=?,total_amount=?,shipping_address_id=?,shipping_method=?,shipping_quote=?,shipping_address_snapshot=? WHERE id=?");
      $u->execute([$subtotal,$shippingAmount,$total,$addressId,$method,json_encode($selected,JSON_THROW_ON_ERROR),json_encode($shipping,JSON_THROW_ON_ERROR),$id]);
      $ins=$this->db->prepare('INSERT INTO checkout_lines(checkout_id,product_id,variant_id,seller_id,quantity,unit_amount,line_total,price_version,warehouse_id,warehouse_candidates,allocation_mode,product_name,sku) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
      foreach($lines as $line)$ins->execute([$id,$line['product_id'],$line['variant_id'],$line['seller_id'],$line['quantity'],$line['unit_amount'],$line['line_total'],$line['price_version'],$line['warehouse_id'],json_encode($line['warehouse_candidates'],JSON_THROW_ON_ERROR),$line['allocation_mode'],$line['product_name'],$line['sku']]);
      $eventId=self::uuid();$payload=['checkout_id'=>$id,'cart_id'=>$cartId,'buyer_id'=>$buyerId,'currency'=>'UZS','subtotal'=>round($subtotal,2),'shipping_amount'=>$shippingAmount,'total_amount'=>$total,'lines'=>$lines,'shipping_address'=>$shipping,'shipping_address_id'=>$addressId,'shipping_method'=>$method,'shipping_quote'=>$selected,'weight_kg'=>$weight];
      $this->db->prepare("INSERT INTO checkout_outbox(event_id,event_type,aggregate_id,payload) VALUES(?,?,?,?)")->execute([$eventId,'checkout.validated',$id,json_encode($payload,JSON_THROW_ON_ERROR)]);
      $this->db->commit();
      return $this->get($id);
    } catch(\Throwable $e) {
      if($this->db->inTransaction())$this->db->rollBack();
      $this->db->prepare("UPDATE checkout_sessions SET status='FAILED',failure_code=? WHERE id=?")->execute([substr($e->getMessage(),0,100),$id]);
      throw $e;
    }
  }
  public function confirmOrder(string $id,string $buyerId): array {
    $checkout=$this->get($id);
    if((string)$checkout['buyer_id']!==$buyerId)throw new RuntimeException('checkout_owner_mismatch');
    if(($checkout['status']??'')==='ORDER_CREATED' && !empty($checkout['order_id']))return ['checkout'=>$checkout,'order_id'=>$checkout['order_id'],'status'=>'ORDER_CREATED'];
    if(($checkout['status']??'')!=='AWAITING_ORDER')throw new RuntimeException('checkout_not_ready_for_order');
    $token=getenv('ORDER_INTERNAL_SERVICE_TOKEN')?:'';
    if(strlen($token)<32)throw new RuntimeException('order_internal_token_not_configured');
    $items=[];
    foreach(($checkout['lines']??[]) as $line){
      // WMS needs a concrete warehouse and Order needs a stable product-name snapshot.
      if(empty($line['warehouse_id'])||empty($line['product_name']))throw new RuntimeException('authoritative_warehouse_and_product_snapshot_required');
      $items[]=['product_id'=>$line['product_id'],'variant_id'=>$line['variant_id']?:'none','seller_id'=>$line['seller_id'],
        'warehouse_id'=>$line['warehouse_id'],'warehouse_candidates'=>$line['warehouse_candidates']??[$line['warehouse_id']],
        'allocation_mode'=>$line['allocation_mode']??'multi','product_name'=>$line['product_name'],'quantity'=>(int)$line['quantity'],
        'unit_price'=>(string)$line['unit_amount'],'sku'=>$line['sku']??null];
    }
    $payload=['checkout_id'=>$id,'customer_id'=>$buyerId,'currency'=>$checkout['currency'],
      'subtotal'=>(string)$checkout['subtotal'],'shipping_amount'=>(string)$checkout['shipping_amount'],
      'total_amount'=>(string)$checkout['total_amount'],'shipping_address_id'=>(int)$checkout['shipping_address_id'],
      'shipping_method'=>$checkout['shipping_method'],'shipping_address'=>json_decode((string)$checkout['shipping_address_snapshot'],true) ?: [],'items'=>$items];
    $base=getenv('ORDER_SERVICE_URL')?:'http://order-api:8086';
    $order=$this->http->post($base.'/v1/internal/orders/from-checkout',$payload,['X-Internal-Service-Token'=>$token,'Idempotency-Key'=>'checkout:'.$id]);
    $orderId=(string)($order['id']??'');if($orderId==='')throw new RuntimeException('order_service_missing_order_id');
    $u=$this->db->prepare("UPDATE checkout_sessions SET order_id=?,status='ORDER_CREATED' WHERE id=? AND buyer_id=? AND status='AWAITING_ORDER'");
    $u->execute([$orderId,$id,$buyerId]);
    return ['checkout'=>$this->get($id),'order_id'=>$orderId,'status'=>'ORDER_CREATED'];
  }
  public function get(string $id): array {
    $q=$this->db->prepare('SELECT * FROM checkout_sessions WHERE id=?');$q->execute([$id]);$s=$q->fetch();if(!$s)throw new RuntimeException('checkout_not_found');
    $l=$this->db->prepare('SELECT product_id,variant_id,seller_id,quantity,unit_amount,line_total,price_version,warehouse_id,warehouse_candidates,allocation_mode,product_name,sku FROM checkout_lines WHERE checkout_id=?');$l->execute([$id]);$s['lines']=$l->fetchAll();foreach($s['lines'] as &$line){$line['warehouse_candidates']=$line['warehouse_candidates']?json_decode($line['warehouse_candidates'],true):[];}unset($line);return $s;
  }
  public function getForBuyer(string $id,string $buyerId): array {
    $checkout=$this->get($id);\n    if(!hash_equals((string)$checkout['buyer_id'],$buyerId))throw new RuntimeException('checkout_not_found');\n    return $checkout;\n  }\n  private static function uuid(): string {$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);$h=bin2hex($d);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
}
