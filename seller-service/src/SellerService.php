<?php
declare(strict_types=1);

final class SellerService {
 private PDO $db; private PDO $identityDb; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $host=getenv('SELLER_DB_HOST')?:'db';$port=getenv('SELLER_DB_PORT')?:'3306';
  $name=getenv('SELLER_DB_NAME')?:'alibozar_seller';$user=getenv('SELLER_DB_USER')?:'root';$pass=getenv('SELLER_DB_PASSWORD')?:'';
  $opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
  $this->db=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$user,$pass,$opts);
  $iname=getenv('IDENTITY_DB_NAME')?:'alibozar_identity';
  $this->identityDb=new PDO("mysql:host={$host};port={$port};dbname={$iname};charset=utf8mb4",$user,$pass,$opts);
  $this->secret=getenv('JWT_SECRET')?:'';if(strlen($this->secret)<32)throw new RuntimeException('JWT_SECRET configuration error',500);
  $this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->audience=getenv('JWT_AUDIENCE')?:'alibozar-api';
 }
 public function authenticate(string $jwt):array{
  $p=explode('.',$jwt);if(count($p)!==3)throw new RuntimeException('unauthorized',401);
  $head=json_decode($this->b64decode($p[0]),true);$c=json_decode($this->b64decode($p[1]),true);
  if(!is_array($head)||($head['alg']??'')!=='HS256'||($head['typ']??'')!=='JWT'||!is_array($c))throw new RuntimeException('unauthorized',401);
  $sig=rtrim(strtr(base64_encode(hash_hmac('sha256',$p[0].'.'.$p[1],$this->secret,true)),'+/','-_'),'=');
  if(!hash_equals($sig,$p[2])||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->audience||(int)($c['exp']??0)<=time()||(int)($c['nbf']??0)>time()||!ctype_digit((string)($c['sub']??'')))throw new RuntimeException('unauthorized',401);
  return $c;
 }
 private function b64decode(string $s):string{$s=strtr($s,'-_','+/');return base64_decode($s.str_repeat('=',(4-strlen($s)%4)%4),true)?:'';}
 public function apply(array $c,array $b):array{
  $uid=(int)$c['sub'];$type=(string)($b['seller_type']??'');$name=trim((string)($b['legal_name']??''));$tax=trim((string)($b['tax_id']??''));$phone=trim((string)($b['phone']??''));$address=trim((string)($b['address']??''));
  if(!in_array($type,['legal_entity','yatt','individual'],true))throw new DomainException('seller_type_must_be_legal_entity_yatt_or_individual');
  if(mbLen($name)<2||mbLen($name)>190)throw new DomainException('legal_name_required');
  if($tax===''||strlen($tax)>40)throw new DomainException('tax_id_required');
  if($phone===''||strlen($phone)>40)throw new DomainException('phone_required');
  if($address===''||mbLen($address)>500)throw new DomainException('address_required');
  $docs=$b['documents']??[];if(!is_array($docs)||count($docs)<1||count($docs)>20)throw new DomainException('at_least_one_document_metadata_required');
  $allowed=['registration_certificate','tax_certificate','passport_or_id','yatt_certificate','bank_details','other'];
  foreach($docs as $d){if(!is_array($d)||!in_array($d['document_type']??'',$allowed,true)||trim((string)($d['storage_key']??''))==='')throw new DomainException('invalid_document_metadata');}
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT id,status FROM seller_applications WHERE user_id=? FOR UPDATE");$q->execute([$uid]);$old=$q->fetch();
   if($old && in_array($old['status'],['pending','approved'],true))throw new DomainException('application_already_exists_or_approved');
   if($old){$id=(int)$old['id'];$this->db->prepare("UPDATE seller_applications SET seller_type=?,legal_name=?,tax_id=?,phone=?,address=?,status='pending',review_note=NULL,submitted_at=UTC_TIMESTAMP(),reviewed_at=NULL,reviewed_by=NULL WHERE id=?")->execute([$type,$name,$tax,$phone,$address,$id]);$this->db->prepare("DELETE FROM seller_documents WHERE application_id=?")->execute([$id]);}
   else{$this->db->prepare("INSERT INTO seller_applications(user_id,seller_type,legal_name,tax_id,phone,address,status) VALUES(?,?,?,?,?,?,'pending')")->execute([$uid,$type,$name,$tax,$phone,$address]);$id=(int)$this->db->lastInsertId();}
   $ins=$this->db->prepare("INSERT INTO seller_documents(application_id,document_type,storage_key,original_name,mime_type) VALUES(?,?,?,?,?)");
   foreach($docs as $d)$ins->execute([$id,$d['document_type'],trim($d['storage_key']),substr((string)($d['original_name']??''),0,190),substr((string)($d['mime_type']??''),0,100)]);
   $this->db->commit();return ['application_id'=>$id,'status'=>'pending','message'=>'application_submitted'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function myApplication(array $c):array{
  $q=$this->db->prepare("SELECT id,seller_type,legal_name,tax_id,phone,address,status,review_note,submitted_at,reviewed_at FROM seller_applications WHERE user_id=? ORDER BY id DESC LIMIT 1");$q->execute([(int)$c['sub']]);$a=$q->fetch();
  if(!$a)throw new RuntimeException('seller_application_not_found',404);
  $d=$this->db->prepare("SELECT document_type,original_name,mime_type,created_at FROM seller_documents WHERE application_id=?");$d->execute([$a['id']]);$a['documents']=$d->fetchAll();return $a;
 }
 public function listApplications(array $query):array{
  $status=(string)($query['status']??'');$page=max(1,(int)($query['page']??1));$limit=min(100,max(1,(int)($query['limit']??25)));$offset=($page-1)*$limit;
  $sql="SELECT id,user_id,seller_type,legal_name,tax_id,phone,address,status,submitted_at FROM seller_applications";$args=[];
  if($status!==''){if(!in_array($status,['pending','approved','rejected','suspended'],true))throw new DomainException('invalid_status');$sql.=" WHERE status=?";$args[]=$status;}
  $sql.=" ORDER BY submitted_at DESC LIMIT {$limit} OFFSET {$offset}";$q=$this->db->prepare($sql);$q->execute($args);return ['items'=>$q->fetchAll(),'page'=>$page,'limit'=>$limit];
 }
 public function review(int $id,array $admin,array $b):array{
  $action=(string)($b['action']??'');$note=trim((string)($b['note']??''));
  if(!in_array($action,['approve','reject','suspend'],true))throw new DomainException('action_must_be_approve_reject_or_suspend');
  if($action!=='approve' && $note==='')throw new DomainException('review_note_required');
  $status=['approve'=>'approved','reject'=>'rejected','suspend'=>'suspended'][$action];
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT user_id,status FROM seller_applications WHERE id=? FOR UPDATE");$q->execute([$id]);$a=$q->fetch();
   if(!$a)throw new RuntimeException('application_not_found',404);
   if($a['status']==='approved' && $action==='approve')throw new DomainException('application_already_approved');
   if($action==='approve'){
    // Do not approve an application unless its Identity account exists and is active.
    $identity=$this->identityDb->prepare("SELECT status,role FROM users WHERE id=? LIMIT 1");
    $identity->execute([(int)$a['user_id']]);$user=$identity->fetch();
    if(!$user || ($user['status']??'')!=='active')throw new DomainException('seller_identity_user_not_active');
    if(($user['role']??'')!=='seller'){
     $promote=$this->identityDb->prepare("UPDATE users SET role='seller' WHERE id=? AND status='active'");
     $promote->execute([(int)$a['user_id']]);
     if($promote->rowCount()!==1)throw new RuntimeException('seller_identity_role_sync_failed');
    }
   }
   if($action==='suspend'||$action==='reject'){
    $demote=$this->identityDb->prepare("UPDATE users SET role='buyer' WHERE id=? AND role='seller'");
    $demote->execute([(int)$a['user_id']]);
   }
   $this->db->prepare("UPDATE seller_applications SET status=?,review_note=?,reviewed_at=UTC_TIMESTAMP(),reviewed_by=? WHERE id=?")->execute([$status,$note?:null,(int)$admin['sub'],$id]);
   $this->db->commit();return ['application_id'=>$id,'status'=>$status,'reviewed_by'=>(int)$admin['sub']];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function approvedSellerForUser(int $userId):array{
  if($userId<1)throw new DomainException('invalid_user_id');
  $q=$this->db->prepare("SELECT id AS seller_id,user_id,status FROM seller_applications WHERE user_id=? AND status='approved' LIMIT 1");
  $q->execute([$userId]);$seller=$q->fetch();
  if(!$seller)throw new RuntimeException('approved_seller_not_found',404);
  return ['seller_id'=>(string)$seller['seller_id'],'user_id'=>(string)$seller['user_id'],'status'=>'approved'];
 }
 public function approvedSellerById(int $sellerId):array{
  if($sellerId<1)throw new DomainException('invalid_seller_id');
  $q=$this->db->prepare("SELECT id AS seller_id,user_id,status FROM seller_applications WHERE id=? AND status='approved' LIMIT 1");
  $q->execute([$sellerId]);$seller=$q->fetch();
  if(!$seller)throw new RuntimeException('approved_seller_not_found',404);
  return ['seller_id'=>(string)$seller['seller_id'],'user_id'=>(string)$seller['user_id'],'status'=>'approved'];
 }
 public function directory(array $query):array{
  $q=$this->db->prepare("SELECT id,legal_name,seller_type,status,submitted_at FROM seller_applications WHERE status='approved' ORDER BY legal_name ASC LIMIT 100");$q->execute();return ['items'=>$q->fetchAll()];
 }
}
function mbLen(string $s):int{return function_exists('mb_strlen')?mb_strlen($s,'UTF-8'):strlen($s);}
