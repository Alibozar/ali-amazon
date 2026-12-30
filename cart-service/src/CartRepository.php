<?php
declare(strict_types=1);
namespace Alibozar\Cart;
use PDO;
use RuntimeException;
final class CartRepository {
  public function __construct(private PDO $db,private PricingClient $pricing){}
  public function getOrCreate(string $ownerType,string $ownerId): array {
    $ownerType=strtoupper($ownerType);
    if(!in_array($ownerType,['USER','GUEST'],true)||$ownerId===''||strlen($ownerId)>128)throw new RuntimeException('invalid_cart_owner');
    $q=$this->db->prepare("SELECT * FROM carts WHERE owner_type=? AND owner_id=? AND status='ACTIVE' LIMIT 1");
    $q->execute([$ownerType,$ownerId]);$cart=$q->fetch();
    if(!$cart){$id=self::uuid();$i=$this->db->prepare("INSERT INTO carts(id,owner_type,owner_id,expires_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))");$i->execute([$id,$ownerType,$ownerId]);$q->execute([$ownerType,$ownerId]);$cart=$q->fetch();}
    return $this->hydrate($cart);
  }
  public function add(string $ownerType,string $ownerId,array $in): array {
    foreach(['product_id','seller_id','quantity'] as $k)if(!isset($in[$k])||$in[$k]==='')throw new RuntimeException('missing_'.$k);
    $qty=filter_var($in['quantity'],FILTER_VALIDATE_INT);if($qty===false||$qty<1||$qty>999)throw new RuntimeException('invalid_quantity');
    $cart=$this->getOrCreate($ownerType,$ownerId);$variant=$in['variant_id']??null;
    $this->db->beginTransaction();
    try{
      $q=$this->db->prepare("SELECT id,quantity FROM cart_items WHERE cart_id=? AND product_id=? AND seller_id=? AND (variant_id <=> ?) FOR UPDATE");
      $q->execute([$cart['id'],$in['product_id'],$in['seller_id'],$variant]);$row=$q->fetch();
      if($row){$next=(int)$row['quantity']+$qty;if($next>999)throw new RuntimeException('quantity_limit_exceeded');$u=$this->db->prepare("UPDATE cart_items SET quantity=? WHERE id=?");$u->execute([$next,$row['id']]);}
      else{$u=$this->db->prepare("INSERT INTO cart_items(cart_id,product_id,variant_id,seller_id,quantity) VALUES(?,?,?,?,?)");$u->execute([$cart['id'],$in['product_id'],$variant,$in['seller_id'],$qty]);}
      $this->bump($cart['id']);$this->db->commit();
    }catch(\Throwable $e){$this->db->rollBack();throw $e;}
    return $this->get($ownerType,$ownerId);
  }
  public function update(string $ownerType,string $ownerId,int $itemId,int $qty): array {
    if($qty<1||$qty>999)throw new RuntimeException('invalid_quantity');
    $cart=$this->getOrCreate($ownerType,$ownerId);
    $q=$this->db->prepare('UPDATE cart_items SET quantity=? WHERE id=? AND cart_id=?');$q->execute([$qty,$itemId,$cart['id']]);
    if($q->rowCount()===0){$c=$this->db->prepare('SELECT id FROM cart_items WHERE id=? AND cart_id=?');$c->execute([$itemId,$cart['id']]);if(!$c->fetch())throw new RuntimeException('cart_item_not_found');}
    $this->bump($cart['id']);return $this->get($ownerType,$ownerId);
  }
  public function remove(string $ownerType,string $ownerId,int $itemId): array {
    $cart=$this->getOrCreate($ownerType,$ownerId);$q=$this->db->prepare('DELETE FROM cart_items WHERE id=? AND cart_id=?');$q->execute([$itemId,$cart['id']]);
    if(!$q->rowCount())throw new RuntimeException('cart_item_not_found');$this->bump($cart['id']);return $this->get($ownerType,$ownerId);
  }
  public function get(string $ownerType,string $ownerId): array {return $this->hydrate($this->findCart($ownerType,$ownerId));}
  public function quote(string $ownerType,string $ownerId): array {
    $cart=$this->get($ownerType,$ownerId);$lines=[];$subtotal=0.0;$currency='UZS';
    foreach($cart['items'] as $item){$q=$this->pricing->quote($item['product_id'],$item['variant_id']);$currency=$q['currency']??$currency;$line=(float)$q['total_amount']*(int)$item['quantity'];$subtotal+=$line;$lines[]=['item_id'=>$item['id'],'product_id'=>$item['product_id'],'quantity'=>(int)$item['quantity'],'unit_amount'=>$q['unit_amount'],'line_total'=>round($line,2),'currency'=>$currency,'price_version'=>$q['price_version']??null];}
    return ['cart_id'=>$cart['id'],'currency'=>$currency,'items'=>$lines,'subtotal'=>round($subtotal,2),'note'=>'Indicative cart quote; checkout must revalidate price and stock.'];
  }
  private function findCart(string $type,string $id): array {$q=$this->db->prepare("SELECT * FROM carts WHERE owner_type=? AND owner_id=? AND status='ACTIVE' LIMIT 1");$q->execute([strtoupper($type),$id]);$r=$q->fetch();if(!$r)throw new RuntimeException('cart_not_found');return $r;}
  private function hydrate(array $cart): array {$q=$this->db->prepare('SELECT id,product_id,variant_id,seller_id,quantity,added_at,updated_at FROM cart_items WHERE cart_id=? ORDER BY added_at');$q->execute([$cart['id']]);$cart['items']=$q->fetchAll();return $cart;}
  private function bump(string $id): void {$q=$this->db->prepare('UPDATE carts SET version=version+1 WHERE id=?');$q->execute([$id]);}
  private static function uuid(): string {$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);$h=bin2hex($d);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
}
