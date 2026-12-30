<?php
declare(strict_types=1);
namespace Alibozar\Catalog;
use PDO;
use InvalidArgumentException;
use RuntimeException;
final class CatalogService {
 public function __construct(private PDO $db) {}
 public function createProduct(array $d,string $key): array {
  foreach(['seller_id','category_id','title','slug'] as $f) if(!isset($d[$f]) || trim((string)$d[$f])==='') throw new InvalidArgumentException("missing_$f");
  if(strlen($key)<8 || strlen($key)>128) throw new InvalidArgumentException('valid_idempotency_key_required');
  if(!is_numeric($d['category_id']) || (int)$d['category_id']<1) throw new InvalidArgumentException('invalid_category_id');
  $variants=$d['variants']??[]; if(!is_array($variants)) throw new InvalidArgumentException('variants_must_be_array');
  foreach($variants as $v) if(!is_array($v)||empty($v['sku'])) throw new InvalidArgumentException('each_variant_requires_sku');
  $hash=hash('sha256',json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
  $q=$this->db->prepare('SELECT public_id,request_hash FROM catalog_products WHERE seller_id=? AND idempotency_key=?'); $q->execute([$d['seller_id'],$key]);
  if($old=$q->fetch()) { if(!hash_equals((string)$old['request_hash'],$hash)) throw new RuntimeException('idempotency_key_payload_conflict'); return $this->getProduct($old['public_id']); }
  $this->db->beginTransaction();
  try {
   $q=$this->db->prepare('INSERT INTO catalog_products(public_id,seller_id,category_id,brand_id,title,slug,description,attributes,status,idempotency_key,request_hash) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
   $id=self::uuid(); $attrs=isset($d['attributes'])?json_encode($d['attributes'],JSON_THROW_ON_ERROR):null;
   $q->execute([$id,$d['seller_id'],(int)$d['category_id'],$d['brand_id']??null,$d['title'],$d['slug'],$d['description']??null,$attrs,'DRAFT',$key,$hash]); $productId=(int)$this->db->lastInsertId();
   $ins=$this->db->prepare('INSERT INTO catalog_variants(product_id,sku,barcode,attributes,weight_grams,length_mm,width_mm,height_mm,warehouse_id) VALUES(?,?,?,?,?,?,?,?,?)');
   foreach($variants as $v) { $ins->execute([$productId,$v['sku'],$v['barcode']??null,isset($v['attributes'])?json_encode($v['attributes'],JSON_THROW_ON_ERROR):null,$v['weight_grams']??null,$v['length_mm']??null,$v['width_mm']??null,$v['height_mm']??null,$v['warehouse_id']??null]); $variantId=(int)$this->db->lastInsertId(); $warehouses=$v['warehouses']??(isset($v['warehouse_id'])?[['warehouse_id'=>$v['warehouse_id']]]:[]); if(!is_array($warehouses)) throw new InvalidArgumentException('variant_warehouses_must_be_array'); $wi=$this->db->prepare('INSERT INTO catalog_variant_warehouses(variant_id,warehouse_id,priority,region,city) VALUES(?,?,?,?,?)'); foreach($warehouses as $w){ if(!is_array($w)||empty($w['warehouse_id'])) throw new InvalidArgumentException('warehouse_id_required'); $wi->execute([$variantId,(string)$w['warehouse_id'],(int)($w['priority']??100),$w['region']??null,$w['city']??null]); } }
   $images=$d['images']??[]; if(!is_array($images)) throw new InvalidArgumentException('images_must_be_array');
   $img=$this->db->prepare('INSERT INTO catalog_images(product_id,variant_id,storage_key,alt_text,sort_order,is_primary) VALUES(?,?,?,?,?,?)');
   foreach($images as $im) { if(empty($im['storage_key'])) throw new InvalidArgumentException('image_storage_key_required'); $img->execute([$productId,$im['variant_id']??null,$im['storage_key'],$im['alt_text']??null,$im['sort_order']??0,(bool)($im['is_primary']??false)]); }
   $this->outbox('catalog.product.created',$id,['product_id'=>$id,'seller_id'=>$d['seller_id'],'category_id'=>(int)$d['category_id'],'title'=>$d['title'],'slug'=>$d['slug'],'status'=>'DRAFT']);
   $this->db->commit(); return $this->getProduct($id);
  } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
 }
 public function getProduct(string $id): array {
  $q=$this->db->prepare('SELECT p.*,c.name category_name,b.name brand_name FROM catalog_products p JOIN catalog_categories c ON c.id=p.category_id LEFT JOIN catalog_brands b ON b.id=p.brand_id WHERE p.public_id=?'); $q->execute([$id]); $p=$q->fetch(); if(!$p) throw new RuntimeException('product_not_found');
  $p['attributes']=$p['attributes']?json_decode($p['attributes'],true):null; $p['variants']=$this->rows('SELECT id,sku,barcode,attributes,weight_grams,length_mm,width_mm,height_mm,is_active FROM catalog_variants WHERE product_id=? ORDER BY id',[$p['id']]);
  foreach($p['variants'] as &$v){$v['attributes']=$v['attributes']?json_decode($v['attributes'],true):null;$v['warehouses']=$this->rows('SELECT warehouse_id,priority,region,city,is_active FROM catalog_variant_warehouses WHERE variant_id=? ORDER BY priority,warehouse_id',[(int)$v['id']]);} unset($v);
  $p['images']=$this->rows('SELECT id,variant_id,storage_key,alt_text,sort_order,is_primary FROM catalog_images WHERE product_id=? ORDER BY sort_order,id',[$p['id']]); unset($p['id'],$p['request_hash'],$p['idempotency_key']); return $p;
 }
 public function getVariantForCheckout(int $variantId): array {
  if($variantId<1) throw new InvalidArgumentException('invalid_variant_id');
  $q=$this->db->prepare("SELECT p.public_id AS product_id,p.seller_id,p.title AS product_name,p.status,v.id AS variant_id,v.sku,v.weight_grams,v.is_active,v.warehouse_id FROM catalog_variants v JOIN catalog_products p ON p.id=v.product_id WHERE v.id=? LIMIT 1");
  $q->execute([$variantId]); $r=$q->fetch();
  if(!$r || $r['status']!=='ACTIVE' || !(bool)$r['is_active']) throw new RuntimeException('active_catalog_variant_not_found');
  $w=$this->db->prepare('SELECT warehouse_id,priority,region,city FROM catalog_variant_warehouses WHERE variant_id=? AND is_active=1 ORDER BY priority,warehouse_id'); $w->execute([$variantId]); $warehouses=$w->fetchAll();
  if(!$warehouses && !empty($r['warehouse_id'])) $warehouses=[['warehouse_id'=>$r['warehouse_id'],'priority'=>100,'region'=>null,'city'=>null]];
  if(!$warehouses) throw new RuntimeException('variant_warehouse_not_configured');
  return ['product_id'=>$r['product_id'],'variant_id'=>(string)$r['variant_id'],'seller_id'=>$r['seller_id'],'product_name'=>$r['product_name'],'sku'=>$r['sku'],'weight_grams'=>$r['weight_grams']===null?null:(int)$r['weight_grams'],'warehouse_id'=>$warehouses[0]['warehouse_id'],'warehouse_candidates'=>$warehouses];
 }
 public function listProducts(array $f): array {
  $where=[];$args=[]; if(!empty($f['status'])){$where[]='p.status=?';$args[]=$f['status'];} if(!empty($f['category_id'])){$where[]='p.category_id=?';$args[]=(int)$f['category_id'];} if(!empty($f['seller_id'])){$where[]='p.seller_id=?';$args[]=$f['seller_id'];}
  $limit=max(1,min(100,(int)($f['limit']??20)));$offset=max(0,(int)($f['offset']??0)); $sql='SELECT p.public_id,p.seller_id,p.title,p.slug,p.status,p.created_at,c.name category_name,b.name brand_name FROM catalog_products p JOIN catalog_categories c ON c.id=p.category_id LEFT JOIN catalog_brands b ON b.id=p.brand_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY p.created_at DESC LIMIT '.$limit.' OFFSET '.$offset;
  $q=$this->db->prepare($sql);$q->execute($args);return ['items'=>$q->fetchAll(),'limit'=>$limit,'offset'=>$offset];
 }
 public function updateStatus(string $id,string $status): array {
  $allowed=['DRAFT','PENDING_REVIEW','ACTIVE','REJECTED','ARCHIVED']; if(!in_array($status,$allowed,true)) throw new InvalidArgumentException('invalid_product_status');
  $this->db->beginTransaction();try{$q=$this->db->prepare('SELECT status FROM catalog_products WHERE public_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();if(!$old)throw new RuntimeException('product_not_found');
   $q=$this->db->prepare('UPDATE catalog_products SET status=? WHERE public_id=?');$q->execute([$status,$id]);$event=$status==='ACTIVE'?'catalog.product.published':($status==='ARCHIVED'?'catalog.product.archived':'catalog.product.updated');$this->outbox($event,$id,['product_id'=>$id,'previous_status'=>$old['status'],'status'=>$status]);$this->db->commit();return $this->getProduct($id);
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private function rows(string $sql,array $args):array{$q=$this->db->prepare($sql);$q->execute($args);return $q->fetchAll();}
 private function outbox(string $type,string $aggregate,array $payload):void{$q=$this->db->prepare('INSERT INTO catalog_outbox(event_id,aggregate_type,aggregate_id,event_type,payload) VALUES(?,?,?,?,?)');$q->execute([self::uuid(),'product',$aggregate,$type,json_encode($payload,JSON_THROW_ON_ERROR)]);}
 private static function uuid():string{$d=random_bytes(16);$d[6]=chr((ord($d[6])&0x0f)|0x40);$d[8]=chr((ord($d[8])&0x3f)|0x80);$h=bin2hex($d);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
}
