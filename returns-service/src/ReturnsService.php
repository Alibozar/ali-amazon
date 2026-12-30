<?php
declare(strict_types=1);
final class ReturnsService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('RETURNS_DB_HOST')?:'db';$p=getenv('RETURNS_DB_PORT')?:'3306';$n=getenv('RETURNS_DB_NAME')?:'alibozar_returns';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('RETURNS_DB_USER')?:'root',getenv('RETURNS_DB_PASSWORD')?:'',[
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
 public function create(array $c,array $b):array{
  $order=trim((string)($b['order_id']??''));$item=trim((string)($b['order_item_ref']??''));$product=trim((string)($b['product_id']??''));
  $qty=(int)($b['quantity']??0);$reason=(string)($b['reason_code']??'');$note=trim((string)($b['customer_note']??''));
  $allowed=['defective','damaged_in_delivery','wrong_item','missing_parts','not_as_described','changed_mind','other'];
  if(!self::isUuid($order)||$item===''||strlen($item)>64||$product===''||strlen($product)>64||$qty<1||$qty>10000||!in_array($reason,$allowed,true)||strlen($note)>1000)throw new DomainException('invalid_return_request');
  $id=uuidReturn();$uid=(string)$c['sub'];
  try{$q=$this->db->prepare("INSERT INTO return_requests(public_id,order_id,order_item_ref,customer_id,product_id,quantity,reason_code,customer_note) VALUES(?,?,?,?,?,?,?,?)");
   $q->execute([$id,$order,$item,$uid,$product,$qty,$reason,$note?:null]);
   $rid=(int)$this->db->lastInsertId();$this->history($rid,null,'requested',(int)$uid,'Customer submitted return request');
  }catch(PDOException $e){if((string)$e->getCode()==='23000')throw new DomainException('return_request_already_exists_for_order_item');throw $e;}
  return ['id'=>$id,'status'=>'requested','message'=>'return_request_submitted'];
 }
 public function mine(array $c):array{
  $q=$this->db->prepare("SELECT public_id,order_id,order_item_ref,product_id,quantity,reason_code,customer_note,status,admin_note,created_at,updated_at FROM return_requests WHERE customer_id=? ORDER BY created_at DESC");
  $q->execute([(string)$c['sub']]);return ['items'=>$q->fetchAll()];
 }
 public function getMine(array $c,string $id):array{
  $q=$this->db->prepare("SELECT * FROM return_requests WHERE public_id=? AND customer_id=?");$q->execute([$id,(string)$c['sub']]);$r=$q->fetch();if(!$r)throw new DomainException('return_not_found');
  return $this->details($r);
 }
 public function adminList(string $status='all'):array{
  $valid=['requested','approved','rejected','in_transit','received','inspected','refund_pending','refunded','closed','all'];
  if(!in_array($status,$valid,true))throw new DomainException('invalid_status');
  $sql="SELECT * FROM return_requests".($status==='all'?'':" WHERE status=?")." ORDER BY created_at DESC LIMIT 300";
  $q=$this->db->prepare($sql);$status==='all'?$q->execute():$q->execute([$status]);return ['items'=>array_map(fn($r)=>$this->details($r),$q->fetchAll())];
 }
 public function transition(array $c,string $id,array $b):array{
  $new=(string)($b['status']??'');$note=trim((string)($b['note']??''));if(strlen($note)>1000)throw new DomainException('note_too_long');
  $allowed=['requested'=>['approved','rejected'],'approved'=>['in_transit','received','closed'],'in_transit'=>['received','closed'],'received'=>['inspected','closed'],'inspected'=>['refund_pending','closed'],'refund_pending'=>['refunded','closed'],'rejected'=>['closed']];
  $this->db->beginTransaction();try{
   $q=$this->db->prepare("SELECT * FROM return_requests WHERE public_id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('return_not_found');
   if(!in_array($new,$allowed[$r['status']]??[],true))throw new DomainException('invalid_return_status_transition');
   $u=$this->db->prepare("UPDATE return_requests SET status=?,admin_note=?,reviewed_by=? WHERE id=?");$u->execute([$new,$note?:null,(int)$c['sub'],$r['id']]);
   $this->history((int)$r['id'],$r['status'],$new,(int)$c['sub'],$note?:null);$this->db->commit();
   return ['id'=>$id,'status'=>$new];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function createRefund(array $c,string $id,array $b):array{
  $amount=(string)($b['amount']??'');$currency=strtoupper((string)($b['currency']??'UZS'));$payment=trim((string)($b['payment_intent_id']??''));
  if(!preg_match('/^(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?$/',$amount)||(float)$amount<=0||!preg_match('/^[A-Z]{3}$/',$currency)||($payment!==''&&!self::isUuid($payment)))throw new DomainException('invalid_refund_fields');
  $this->db->beginTransaction();try{
   $q=$this->db->prepare("SELECT * FROM return_requests WHERE public_id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('return_not_found');
   if($r['status']!=='refund_pending')throw new DomainException('return_not_ready_for_refund');
   $x=$this->db->prepare("SELECT public_id FROM refund_records WHERE return_id=?");$x->execute([$r['id']]);if($x->fetch())throw new DomainException('refund_already_exists');
   $rid=uuidReturn();$i=$this->db->prepare("INSERT INTO refund_records(public_id,return_id,order_id,payment_intent_id,amount,currency,status,created_by) VALUES(?,?,?,?,?,?,'pending',?)");
   $i->execute([$rid,$r['id'],$r['order_id'],$payment?:null,$amount,$currency,(int)$c['sub']]);$this->db->commit();
   return ['refund_id'=>$rid,'status'=>'pending','amount'=>$amount,'currency'=>$currency,'message'=>'refund_record_created_not_sent_to_payment_provider'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();if($e instanceof PDOException&&(string)$e->getCode()==='23000')throw new DomainException('refund_already_exists');throw $e;}
 }
 public function updateRefund(array $c,string $id,array $b):array{
  $status=(string)($b['status']??'');$ref=trim((string)($b['provider_reference']??''));$fail=trim((string)($b['failure_reason']??''));
  if(!in_array($status,['submitted_to_provider','completed','failed','cancelled'],true)||strlen($ref)>128||strlen($fail)>500)throw new DomainException('invalid_refund_status');
  $this->db->beginTransaction();try{
   $q=$this->db->prepare("SELECT * FROM refund_records WHERE public_id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('refund_not_found');
   $allowed=['pending'=>['submitted_to_provider','failed','cancelled'],'submitted_to_provider'=>['completed','failed']];
   if(!in_array($status,$allowed[$r['status']]??[],true))throw new DomainException('invalid_refund_status_transition');
   $u=$this->db->prepare("UPDATE refund_records SET status=?,provider_reference=?,failure_reason=? WHERE id=?");$u->execute([$status,$ref?:null,$fail?:null,$r['id']]);
   if($status==='completed'){$x=$this->db->prepare("UPDATE return_requests SET status='refunded' WHERE id=? AND status='refund_pending'");$x->execute([$r['return_id']]);}
   $this->db->commit();return ['refund_id'=>$id,'status'=>$status,'note'=>'Status is an operator/provider-reported value; no payment provider API is called by this service.'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private function details(array $r):array{
  $h=$this->db->prepare("SELECT from_status,to_status,actor_user_id,note,created_at FROM return_status_history WHERE return_id=? ORDER BY created_at ASC");$h->execute([$r['id']]);
  $f=$this->db->prepare("SELECT public_id,payment_intent_id,amount,currency,status,provider_reference,failure_reason,created_at,updated_at FROM refund_records WHERE return_id=?");$f->execute([$r['id']]);
  return ['id'=>$r['public_id'],'order_id'=>$r['order_id'],'order_item_ref'=>$r['order_item_ref'],'customer_id'=>$r['customer_id'],'product_id'=>$r['product_id'],'quantity'=>(int)$r['quantity'],'reason_code'=>$r['reason_code'],'customer_note'=>$r['customer_note'],'status'=>$r['status'],'admin_note'=>$r['admin_note'],'created_at'=>$r['created_at'],'updated_at'=>$r['updated_at'],'history'=>$h->fetchAll(),'refund'=>$f->fetch()?:null];
 }
 private function history(int $rid,?string $from,string $to,int $actor,?string $note):void{$q=$this->db->prepare("INSERT INTO return_status_history(return_id,from_status,to_status,actor_user_id,note) VALUES(?,?,?,?,?)");$q->execute([$rid,$from,$to,$actor,$note]);}
 private static function isUuid(string $v):bool{return (bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i',$v);}
}
function uuidReturn():string{$d=random_bytes(16);$d[6]=chr((ord($d[6])&15)|64);$d[8]=chr((ord($d[8])&63)|128);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
