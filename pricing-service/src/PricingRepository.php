<?php
declare(strict_types=1);
namespace Alibozar\Pricing;
use PDO;
use RuntimeException;
final class PricingRepository {
  public function __construct(private PDO $db) {}
  public function setPrice(array $in): array {
    foreach (['product_id','seller_id','amount'] as $k) if (!isset($in[$k]) || $in[$k] === '') throw new RuntimeException('missing_'.$k);
    $amount = (float)$in['amount'];
    if (!is_finite($amount) || $amount < 0) throw new RuntimeException('invalid_amount');
    $currency = strtoupper((string)($in['currency'] ?? 'UZS'));
    if (!preg_match('/^[A-Z]{3}$/',$currency)) throw new RuntimeException('invalid_currency');
    $this->db->beginTransaction();
    try {
      $q = $this->db->prepare("SELECT * FROM product_prices WHERE product_id=? AND seller_id=? AND ((variant_id IS NULL AND ? IS NULL) OR variant_id=?) AND is_active=1 ORDER BY id DESC LIMIT 1 FOR UPDATE");
      $variant = $in['variant_id'] ?? null;
      $q->execute([$in['product_id'],$in['seller_id'],$variant,$variant]);
      $old = $q->fetch();
      if ($old) {
        $u = $this->db->prepare("UPDATE product_prices SET amount=?,currency=?,compare_at_amount=?,valid_from=COALESCE(?,NOW()),valid_until=?,version=version+1 WHERE id=?");
        $u->execute([$amount,$currency,$in['compare_at_amount'] ?? null,$in['valid_from'] ?? null,$in['valid_until'] ?? null,$old['id']]);
        $priceId = (int)$old['id']; $oldAmount = $old['amount'];
      } else {
        $u = $this->db->prepare("INSERT INTO product_prices(product_id,variant_id,seller_id,currency,amount,compare_at_amount,valid_from,valid_until) VALUES(?,?,?,?,?,?,COALESCE(?,NOW()),?)");
        $u->execute([$in['product_id'],$variant,$in['seller_id'],$currency,$amount,$in['compare_at_amount'] ?? null,$in['valid_from'] ?? null,$in['valid_until'] ?? null]);
        $priceId = (int)$this->db->lastInsertId(); $oldAmount = null;
      }
      $h = $this->db->prepare("INSERT INTO price_history(price_id,old_amount,new_amount,changed_by,reason) VALUES(?,?,?,?,?)");
      $h->execute([$priceId,$oldAmount,$amount,$in['changed_by'] ?? null,$in['reason'] ?? 'price_updated']);
      $eventId = self::uuid();
      $payload = ['price_id'=>$priceId,'product_id'=>$in['product_id'],'variant_id'=>$variant,'seller_id'=>$in['seller_id'],'amount'=>$amount,'currency'=>$currency,'version'=>(int)($old['version'] ?? 0)+1];
      $o = $this->db->prepare("INSERT INTO pricing_outbox(event_id,event_type,aggregate_id,payload) VALUES(?,?,?,?)");
      $o->execute([$eventId,'pricing.price.updated',(string)$in['product_id'],json_encode($payload,JSON_THROW_ON_ERROR)]);
      $this->db->commit();
      return ['price_id'=>$priceId,'event_id'=>$eventId,'price'=>$payload];
    } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
  }
  public function getPrice(string $productId, ?string $variantId = null): ?array {
    $q = $this->db->prepare("SELECT id,product_id,variant_id,seller_id,currency,amount,compare_at_amount,valid_from,valid_until,version FROM product_prices WHERE product_id=? AND is_active=1 AND (valid_from IS NULL OR valid_from<=NOW()) AND (valid_until IS NULL OR valid_until>NOW()) AND ((variant_id IS NULL AND ? IS NULL) OR variant_id=?) ORDER BY variant_id IS NOT NULL DESC, valid_from DESC, id DESC LIMIT 1");
    $q->execute([$productId,$variantId,$variantId]); $r=$q->fetch(); return $r ?: null;
  }
  public function quote(string $productId, string $sellerId, ?string $variantId, ?string $code): array {
    if($sellerId==='') throw new RuntimeException('seller_id_required');
    $q=$this->db->prepare("SELECT id,product_id,variant_id,seller_id,currency,amount,compare_at_amount,valid_from,valid_until,version FROM product_prices WHERE product_id=? AND seller_id=? AND is_active=1 AND (valid_from IS NULL OR valid_from<=NOW()) AND (valid_until IS NULL OR valid_until>NOW()) AND ((variant_id IS NULL AND ? IS NULL) OR variant_id=?) ORDER BY variant_id IS NOT NULL DESC, valid_from DESC, id DESC LIMIT 1");
    $q->execute([$productId,$sellerId,$variantId,$variantId]); $price=$q->fetch() ?: null;
    if (!$price) throw new RuntimeException('active_price_not_found');
    $subtotal=(float)$price['amount']; $discount=0.0; $promo=null;
    if ($code) {
      $q=$this->db->prepare("SELECT * FROM pricing_promotions WHERE code=? AND status='ACTIVE' AND starts_at<=NOW() AND ends_at>NOW() AND (usage_limit IS NULL OR usage_count<usage_limit) LIMIT 1");
      $q->execute([strtoupper($code)]); $promo=$q->fetch();
      if (!$promo) throw new RuntimeException('promotion_not_available');
      if ($promo['currency'] && $promo['currency'] !== $price['currency']) throw new RuntimeException('promotion_currency_mismatch');
      if ($subtotal < (float)$promo['min_order_amount']) throw new RuntimeException('promotion_minimum_not_met');
      $discount = $promo['discount_type']==='PERCENT' ? $subtotal*(float)$promo['discount_value']/100 : (float)$promo['discount_value'];
      if ($promo['max_discount_amount'] !== null) $discount=min($discount,(float)$promo['max_discount_amount']);
      $discount=min($subtotal,max(0,$discount));
    }
    return ['product_id'=>$productId,'variant_id'=>$variantId,'currency'=>$price['currency'],'unit_amount'=>$subtotal,'discount_amount'=>round($discount,2),'total_amount'=>round($subtotal-$discount,2),'promotion_code'=>$promo['code'] ?? null,'price_version'=>(int)$price['version']];
  }
  private static function uuid(): string { $d=random_bytes(16); $d[6]=chr((ord($d[6])&15)|64); $d[8]=chr((ord($d[8])&63)|128); $h=bin2hex($d); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
}
