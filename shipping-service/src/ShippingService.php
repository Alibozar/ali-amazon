<?php
declare(strict_types=1);
final class ShippingService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('SHIPPING_DB_HOST')?:'db';$p=getenv('SHIPPING_DB_PORT')?:'3306';$n=getenv('SHIPPING_DB_NAME')?:'alibozar_shipping';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('SHIPPING_DB_USER')?:'root',getenv('SHIPPING_DB_PASSWORD')?:'',[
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
 private function admin(array $c):void{if(($c['role']??'')!=='admin')throw new DomainException('admin_required');}
 public function methods():array{return ['items'=>$this->db->query("SELECT code,name,description FROM delivery_methods WHERE active=1 ORDER BY name")->fetchAll()];}
 public function quote(array $b):array{
  $region=trim((string)($b['region']??''));$city=trim((string)($b['city']??''));$weight=(float)($b['weight_kg']??0);$subtotal=(float)($b['subtotal']??0);
  if($region===''||$city===''||$weight<0||$weight>1000||$subtotal<0)throw new DomainException('invalid_quote_fields');
  $q=$this->db->prepare("SELECT m.code,m.name,r.base_fee,r.per_kg_fee,r.free_from,r.eta_min_days,r.eta_max_days FROM delivery_rates r JOIN delivery_methods m ON m.id=r.method_id JOIN delivery_zones z ON z.id=r.zone_id WHERE z.region=? AND z.city=? AND z.active=1 AND m.active=1 AND r.active=1");
  $q->execute([$region,$city]);$items=[];foreach($q->fetchAll() as $r){$fee=($r['free_from']!==null&&$subtotal>=(float)$r['free_from'])?0:(float)$r['base_fee']+$weight*(float)$r['per_kg_fee'];$items[]=['method_code'=>$r['code'],'method_name'=>$r['name'],'fee'=>number_format($fee,2,'.',''),'currency'=>'UZS','eta_min_days'=>(int)$r['eta_min_days'],'eta_max_days'=>(int)$r['eta_max_days']];}
  return ['region'=>$region,'city'=>$city,'quotes'=>$items];
 }
 public function create(array $c,array $b):array{
  $ful=trim((string)($b['fulfillment_id']??''));$order=trim((string)($b['order_id']??''));$method=trim((string)($b['method_code']??''));$name=trim((string)($b['recipient_name']??''));$phone=trim((string)($b['recipient_phone']??''));$region=trim((string)($b['region']??''));$city=trim((string)($b['city']??''));$street=trim((string)($b['street_address']??''));$weight=(float)($b['weight_kg']??0);$subtotal=(string)($b['subtotal']??'');
  if(!self::uuid($ful)||!self::uuid($order)||$method===''||$name===''||$phone===''||$region===''||$city===''||$street===''||$weight<0||$weight>1000||!preg_match('/^(0|[1-9][0-9]{0,11})(\.[0-9]{1,2})?$/',$subtotal))throw new DomainException('invalid_delivery_job');
  // Never trust a client-supplied fee: calculate it from the active server-side rate.
  $q=$this->db->prepare("SELECT m.id,r.base_fee,r.per_kg_fee,r.free_from FROM delivery_rates r JOIN delivery_methods m ON m.id=r.method_id JOIN delivery_zones z ON z.id=r.zone_id WHERE m.code=? AND z.region=? AND z.city=? AND m.active=1 AND z.active=1 AND r.active=1");$q->execute([$method,$region,$city]);$rate=$q->fetch();if(!$rate)throw new DomainException('delivery_rate_not_found');
  $fee=($rate['free_from']!==null&&(float)$subtotal>=(float)$rate['free_from'])?0:(float)$rate['base_fee']+$weight*(float)$rate['per_kg_fee'];$fee=number_format($fee,2,'.','');
  $id=self::uuid4();$tracking='ALB'.strtoupper(bin2hex(random_bytes(8)));
  try{$this->db->beginTransaction();$q=$this->db->prepare("INSERT INTO delivery_jobs(public_id,fulfillment_id,order_id,customer_id,method_code,recipient_name,recipient_phone,region,city,street_address,delivery_note,weight_kg,fee,tracking_number) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
   $q->execute([$id,$ful,$order,(int)$c['sub'],$method,$name,$phone,$region,$city,$street,trim((string)($b['delivery_note']??''))?:null,$weight,$fee,$tracking]);
   $job=(int)$this->db->lastInsertId();$this->event($job,'created','Delivery job created',(int)$c['sub']);$this->db->commit();
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof PDOException&&(string)$e->getCode()==='23000')throw new DomainException('delivery_job_already_exists');throw $e;}
  return ['delivery_id'=>$id,'tracking_number'=>$tracking,'status'=>'created','message'=>'delivery_job_created'];
 }
 public function mine(array $c):array{$q=$this->db->prepare("SELECT public_id,order_id,method_code,fee,currency,status,tracking_number,created_at,updated_at FROM delivery_jobs WHERE customer_id=? ORDER BY created_at DESC");$q->execute([(int)$c['sub']]);return ['items'=>$q->fetchAll()];}
 public function track(string $tracking):array{$q=$this->db->prepare("SELECT public_id,order_id,method_code,status,tracking_number,created_at,updated_at FROM delivery_jobs WHERE tracking_number=?");$q->execute([$tracking]);$j=$q->fetch();if(!$j)throw new DomainException('delivery_not_found');$e=$this->db->prepare("SELECT status,note,created_at FROM delivery_events WHERE job_id=(SELECT id FROM delivery_jobs WHERE tracking_number=?) ORDER BY id");$e->execute([$tracking]);$j['events']=$e->fetchAll();return $j;}
 public function adminList(array $c):array{$this->admin($c);$q=$this->db->query("SELECT public_id,order_id,customer_id,status,method_code,fee,tracking_number,courier_id,created_at FROM delivery_jobs ORDER BY created_at DESC LIMIT 300");return ['items'=>$q->fetchAll()];}
 public function createCourier(array $c,array $b):array{$this->admin($c);$name=trim((string)($b['full_name']??''));$phone=trim((string)($b['phone']??''));$vehicle=trim((string)($b['vehicle_type']??'motorcycle'));if($name===''||$phone==='')throw new DomainException('invalid_courier');$q=$this->db->prepare("INSERT INTO couriers(user_id,full_name,phone,vehicle_type) VALUES(?,?,?,?)");$q->execute([isset($b['user_id'])?(int)$b['user_id']:null,$name,$phone,$vehicle]);return ['courier_id'=>(int)$this->db->lastInsertId(),'status'=>'active'];}
 public function assign(array $c,string $id,array $b):array{$this->admin($c);$courier=(int)($b['courier_id']??0);$this->db->beginTransaction();try{$q=$this->db->prepare("SELECT * FROM delivery_jobs WHERE public_id=? FOR UPDATE");$q->execute([$id]);$j=$q->fetch();if(!$j)throw new DomainException('delivery_not_found');$x=$this->db->prepare("SELECT id FROM couriers WHERE id=? AND status='active'");$x->execute([$courier]);if(!$x->fetch())throw new DomainException('active_courier_not_found');if($j['status']!=='created')throw new DomainException('delivery_not_assignable');$u=$this->db->prepare("UPDATE delivery_jobs SET courier_id=?,status='assigned' WHERE id=?");$u->execute([$courier,$j['id']]);$this->event((int)$j['id'],'assigned','Courier assigned',(int)$c['sub']);$this->db->commit();return ['delivery_id'=>$id,'status'=>'assigned','courier_id'=>$courier];}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}}
 public function status(array $c,string $id,array $b):array{$new=(string)($b['status']??'');$note=trim((string)($b['note']??''));$map=['assigned'=>['picked_up','cancelled'],'picked_up'=>['in_transit','failed'],'in_transit'=>['delivered','failed'],'failed'=>['assigned','cancelled']];$this->db->beginTransaction();try{$q=$this->db->prepare("SELECT * FROM delivery_jobs WHERE public_id=? FOR UPDATE");$q->execute([$id]);$j=$q->fetch();if(!$j)throw new DomainException('delivery_not_found');if(($c['role']??'')!=='admin'&&(int)($j['courier_id']??0)!==(int)$c['sub'])throw new DomainException('delivery_forbidden');if(!in_array($new,$map[$j['status']]??[],true))throw new DomainException('invalid_delivery_status_transition');$u=$this->db->prepare("UPDATE delivery_jobs SET status=? WHERE id=?");$u->execute([$new,$j['id']]);$this->event((int)$j['id'],$new,$note?:null,(int)$c['sub']);$this->db->commit();return ['delivery_id'=>$id,'status'=>$new];}catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}}
 private function event(int $id,string $status,?string $note,int $actor):void{$q=$this->db->prepare("INSERT INTO delivery_events(job_id,status,note,actor_id) VALUES(?,?,?,?)");$q->execute([$id,$status,$note,$actor]);}
 private static function uuid(string $s):bool{return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$s);}
 private static function uuid4():string{$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);$h=bin2hex($d);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
}
