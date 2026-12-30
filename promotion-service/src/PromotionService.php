<?php
declare(strict_types=1);
final class PromotionService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('PROMO_DB_HOST')?:'db';$p=getenv('PROMO_DB_PORT')?:'3306';$n=getenv('PROMO_DB_NAME')?:'alibozar_promotion';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('PROMO_DB_USER')?:'root',getenv('PROMO_DB_PASSWORD')?:'',[
   PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $this->secret=getenv('JWT_SECRET')?:'';$this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->audience=getenv('JWT_AUDIENCE')?:'alibozar-api';
  if(strlen($this->secret)<32)throw new RuntimeException('jwt_secret_invalid');
 }
 public function claims():array{
  $h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\s+(\S+)$/i',$h,$m))throw new RuntimeException('unauthorized');
  $a=explode('.',$m[1]);if(count($a)!==3)throw new RuntimeException('unauthorized');
  $expected=rtrim(strtr(base64_encode(hash_hmac('sha256',$a[0].'.'.$a[1],$this->secret,true)),'+/','-_'),'=');
  if(!hash_equals($expected,$a[2]))throw new RuntimeException('unauthorized');
  $c=json_decode(base64_decode(strtr($a[1],'-_','+/')),true);
  if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->audience||(int)($c['exp']??0)<=time())throw new RuntimeException('unauthorized');
  return $c;
 }
 public function createCampaign(array $c,array $b):array{
  $name=trim((string)($b['name']??''));$start=(string)($b['starts_at']??'');$end=(string)($b['ends_at']??'');
  if($name===''||strlen($name)>180||!$this->validDate($start)||!$this->validDate($end)||strtotime($end)<=strtotime($start))throw new DomainException('invalid_campaign_fields');
  $desc=trim((string)($b['description']??''));$id=uuidPromo();
  $q=$this->db->prepare("INSERT INTO promotion_campaigns(public_id,name,description,status,starts_at,ends_at,created_by) VALUES(?,?,?,'draft',?,?,?)");
  $q->execute([$id,$name,$desc?:null,$start,$end,(int)$c['sub']]);
  return ['id'=>$id,'status'=>'draft'];
 }
 public function setCampaignStatus(string $id,string $status):array{
  if(!in_array($status,['active','paused','ended'],true))throw new DomainException('invalid_campaign_status');
  $q=$this->db->prepare("UPDATE promotion_campaigns SET status=? WHERE public_id=?");$q->execute([$status,$id]);
  if($q->rowCount()===0){$x=$this->db->prepare("SELECT id FROM promotion_campaigns WHERE public_id=?");$x->execute([$id]);if(!$x->fetch())throw new DomainException('campaign_not_found');}
  return ['id'=>$id,'status'=>$status];
 }
 public function createCoupon(array $b):array{
  $campaign=trim((string)($b['campaign_id']??''));$code=strtoupper(trim((string)($b['code']??'')));
  $type=(string)($b['discount_type']??'');$fixed=isset($b['fixed_amount_uzs'])?(int)$b['fixed_amount_uzs']:null;
  $bps=isset($b['percent_bps'])?(int)$b['percent_bps']:null;$cap=isset($b['max_discount_uzs'])?(int)$b['max_discount_uzs']:null;
  $min=(int)($b['min_order_uzs']??0);$limit=isset($b['usage_limit'])?(int)$b['usage_limit']:null;$per=(int)($b['per_user_limit']??1);
  if($code===''||strlen($code)>64||!preg_match('/^[A-Z0-9_-]+$/',$code)||$min<0||$per<1||($limit!==null&&$limit<1))throw new DomainException('invalid_coupon_fields');
  if(($type==='fixed'&&($fixed===null||$fixed<1||$bps!==null))||($type==='percent'&&($bps===null||$bps<1||$bps>10000||$fixed!==null))||!in_array($type,['fixed','percent'],true)||($cap!==null&&$cap<1))throw new DomainException('invalid_discount_configuration');
  $q=$this->db->prepare("SELECT id FROM promotion_campaigns WHERE public_id=?");$q->execute([$campaign]);$row=$q->fetch();if(!$row)throw new DomainException('campaign_not_found');
  try{$i=$this->db->prepare("INSERT INTO promotion_coupons(campaign_id,code,discount_type,fixed_amount_uzs,percent_bps,max_discount_uzs,min_order_uzs,usage_limit,per_user_limit) VALUES(?,?,?,?,?,?,?,?,?)");
   $i->execute([$row['id'],$code,$type,$fixed,$bps,$cap,$min,$limit,$per]);
  }catch(PDOException $e){if((string)$e->getCode()==='23000')throw new DomainException('coupon_code_already_exists');throw $e;}
  return ['code'=>$code,'campaign_id'=>$campaign,'status'=>'created'];
 }
 public function adminCampaigns():array{
  $q=$this->db->query("SELECT public_id,name,description,status,starts_at,ends_at,created_at FROM promotion_campaigns ORDER BY created_at DESC LIMIT 200");
  return ['items'=>$q->fetchAll()];
 }
 public function adminCoupons():array{
  $q=$this->db->query("SELECT cp.code,cp.discount_type,cp.fixed_amount_uzs,cp.percent_bps,cp.max_discount_uzs,cp.min_order_uzs,cp.usage_limit,cp.per_user_limit,cp.usage_count,cp.is_active,ca.public_id campaign_id,ca.name campaign_name FROM promotion_coupons cp JOIN promotion_campaigns ca ON ca.id=cp.campaign_id ORDER BY cp.created_at DESC LIMIT 500");
  return ['items'=>$q->fetchAll()];
 }
 public function activeCampaigns():array{
  $q=$this->db->query("SELECT public_id,name,description,starts_at,ends_at FROM promotion_campaigns WHERE status='active' AND starts_at<=UTC_TIMESTAMP() AND ends_at>UTC_TIMESTAMP() ORDER BY ends_at ASC");
  return ['items'=>$q->fetchAll()];
 }
 public function validateCoupon(array $c,array $b):array{
  $code=strtoupper(trim((string)($b['code']??'')));$subtotal=(int)($b['subtotal_uzs']??-1);
  if($code===''||$subtotal<0||$subtotal>9000000000000)throw new DomainException('invalid_coupon_validation_request');
  $q=$this->db->prepare("SELECT cp.*,ca.public_id campaign_public_id,ca.status campaign_status,ca.starts_at,ca.ends_at FROM promotion_coupons cp JOIN promotion_campaigns ca ON ca.id=cp.campaign_id WHERE cp.code=? LIMIT 1");
  $q->execute([$code]);$r=$q->fetch();if(!$r||!(bool)$r['is_active'])throw new DomainException('coupon_unavailable');
  if($r['campaign_status']!=='active'||strtotime($r['starts_at'])>time()||strtotime($r['ends_at'])<=time())throw new DomainException('campaign_not_active');
  if($subtotal<(int)$r['min_order_uzs'])throw new DomainException('minimum_order_not_met');
  if($r['usage_limit']!==null&&(int)$r['usage_count']>=(int)$r['usage_limit'])throw new DomainException('coupon_usage_limit_reached');
  $u=$this->db->prepare("SELECT COUNT(*) total FROM promotion_redemptions WHERE coupon_id=? AND user_id=?");$u->execute([$r['id'],(int)$c['sub']]);
  if((int)$u->fetch()['total']>=(int)$r['per_user_limit'])throw new DomainException('per_user_limit_reached');
  $discount=$r['discount_type']==='fixed'?(int)$r['fixed_amount_uzs']:(int)intdiv($subtotal*(int)$r['percent_bps'],10000);
  if($r['max_discount_uzs']!==null)$discount=min($discount,(int)$r['max_discount_uzs']);
  $discount=min($discount,$subtotal);
  return ['valid'=>true,'code'=>$code,'discount_uzs'=>$discount,'subtotal_uzs'=>$subtotal,'estimated_total_uzs'=>$subtotal-$discount,'currency'=>'UZS','campaign_id'=>$r['campaign_public_id'],'note'=>'Estimate only: subtotal must be independently recalculated by Pricing/Checkout before order confirmation.'];
 }
 public function redeem(array $c,array $b):array{
  $code=strtoupper(trim((string)($b['code']??'')));$order=trim((string)($b['order_id']??''));$subtotal=(int)($b['subtotal_uzs']??-1);$customer=(int)($b['customer_user_id']??0);
  if($code===''||$order===''||strlen($order)>100||$subtotal<0||$subtotal>9000000000000||$customer<1)throw new DomainException('invalid_redemption_request');
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT cp.*,ca.status campaign_status,ca.starts_at,ca.ends_at FROM promotion_coupons cp JOIN promotion_campaigns ca ON ca.id=cp.campaign_id WHERE cp.code=? FOR UPDATE");$q->execute([$code]);$r=$q->fetch();
   if(!$r||!(bool)$r['is_active']||$r['campaign_status']!=='active'||strtotime($r['starts_at'])>time()||strtotime($r['ends_at'])<=time())throw new DomainException('coupon_unavailable');
   if($subtotal<(int)$r['min_order_uzs'])throw new DomainException('minimum_order_not_met');
   if($r['usage_limit']!==null&&(int)$r['usage_count']>=(int)$r['usage_limit'])throw new DomainException('coupon_usage_limit_reached');
   $u=$this->db->prepare("SELECT COUNT(*) total FROM promotion_redemptions WHERE coupon_id=? AND user_id=?");$u->execute([$r['id'],$customer]);if((int)$u->fetch()['total']>=(int)$r['per_user_limit'])throw new DomainException('per_user_limit_reached');
   $discount=$r['discount_type']==='fixed'?(int)$r['fixed_amount_uzs']:(int)intdiv($subtotal*(int)$r['percent_bps'],10000);
   if($r['max_discount_uzs']!==null)$discount=min($discount,(int)$r['max_discount_uzs']);$discount=min($discount,$subtotal);
   $i=$this->db->prepare("INSERT INTO promotion_redemptions(coupon_id,campaign_id,user_id,order_id,subtotal_uzs,discount_uzs) VALUES(?,?,?,?,?,?)");
   $i->execute([$r['id'],$r['campaign_id'],$customer,$order,$subtotal,$discount]);
   $this->db->prepare("UPDATE promotion_coupons SET usage_count=usage_count+1 WHERE id=?")->execute([$r['id']]);
   $this->db->commit();return ['redeemed'=>true,'code'=>$code,'order_id'=>$order,'discount_uzs'=>$discount,'currency'=>'UZS'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof PDOException&&(string)$e->getCode()==='23000')throw new DomainException('coupon_already_redeemed_for_order');throw $e;}
 }
 private function validDate(string $v):bool{$d=DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$v);return $d!==false&&$d->format('Y-m-d H:i:s')===$v;}
}
function uuidPromo():string{$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
