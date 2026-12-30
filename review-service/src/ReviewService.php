<?php
declare(strict_types=1);
final class ReviewService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('REVIEW_DB_HOST')?:'db';$p=getenv('REVIEW_DB_PORT')?:'3306';$n=getenv('REVIEW_DB_NAME')?:'alibozar_review';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('REVIEW_DB_USER')?:'root',getenv('REVIEW_DB_PASSWORD')?:'',[
   PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $this->secret=getenv('JWT_SECRET')?:'';$this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->audience=getenv('JWT_AUDIENCE')?:'alibozar-api';
  if(strlen($this->secret)<32)throw new RuntimeException('jwt_secret_invalid');
 }
 public function claims():array{
  $h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\\s+(\\S+)$/i',$h,$m))throw new RuntimeException('unauthorized');
  $a=explode('.',$m[1]);if(count($a)!==3)throw new RuntimeException('unauthorized');
  $expected=rtrim(strtr(base64_encode(hash_hmac('sha256',$a[0].'.'.$a[1],$this->secret,true)),'+/','-_'),'=');
  if(!hash_equals($expected,$a[2]))throw new RuntimeException('unauthorized');
  $c=json_decode(base64_decode(strtr($a[1],'-_','+/')),true);
  if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->audience||(int)($c['exp']??0)<=time())throw new RuntimeException('unauthorized');
  return $c;
 }
 public function create(array $c,array $b):array{
  $uid=(int)($c['sub']??0);$pid=(int)($b['product_id']??0);$rating=(int)($b['rating']??0);$body=trim((string)($b['body']??''));
  if($uid<1||$pid<1||$rating<1||$rating>5||strlen($body)<10||strlen($body)>5000)throw new DomainException('invalid_review_fields');
  $title=trim((string)($b['title']??''));if(strlen($title)>160)throw new DomainException('title_too_long');
  $seller=trim((string)($b['seller_id']??''));if($seller!==''&&strlen($seller)>36)throw new DomainException('invalid_seller_id');
  $id=uuidv4();
  try{$q=$this->db->prepare("INSERT INTO reviews(public_id,product_id,seller_id,user_id,rating,title,body,status,verified_purchase) VALUES(?,?,?,?,?,?,?,'pending',0)");
   $q->execute([$id,$pid,$seller?:null,$uid,$rating,$title?:null,$body]);
  }catch(PDOException $e){if((string)$e->getCode()==='23000')throw new DomainException('review_already_exists_for_product');throw $e;}
  return ['id'=>$id,'status'=>'pending','verified_purchase'=>false,'message'=>'review_submitted_for_moderation'];
 }
 public function listProduct(int $pid,int $page=1):array{
  if($pid<1)throw new DomainException('invalid_product_id');$page=max(1,$page);$limit=20;$off=($page-1)*$limit;
  $q=$this->db->prepare("SELECT public_id,product_id,seller_id,rating,title,body,verified_purchase,helpful_count,created_at FROM reviews WHERE product_id=? AND status='approved' ORDER BY created_at DESC LIMIT $limit OFFSET $off");
  $q->execute([$pid]);$rows=$q->fetchAll();
  $s=$this->db->prepare("SELECT COUNT(*) total,ROUND(AVG(rating),2) average_rating FROM reviews WHERE product_id=? AND status='approved'");$s->execute([$pid]);$summary=$s->fetch();
  return ['summary'=>$summary,'items'=>$rows,'page'=>$page,'per_page'=>$limit];
 }
 public function mine(array $c):array{$q=$this->db->prepare("SELECT public_id,product_id,rating,title,body,status,verified_purchase,created_at FROM reviews WHERE user_id=? ORDER BY created_at DESC");$q->execute([(int)$c['sub']]);return ['items'=>$q->fetchAll()];}
 public function vote(array $c,string $id):array{
  $q=$this->db->prepare("SELECT id,status FROM reviews WHERE public_id=?");$q->execute([$id]);$r=$q->fetch();if(!$r||$r['status']!=='approved')throw new DomainException('review_not_found');
  try{$this->db->prepare("INSERT INTO review_votes(review_id,user_id) VALUES(?,?)")->execute([$r['id'],(int)$c['sub']]);$this->db->prepare("UPDATE reviews SET helpful_count=helpful_count+1 WHERE id=?")->execute([$r['id']]);}
  catch(PDOException $e){if((string)$e->getCode()==='23000')throw new DomainException('already_voted');throw $e;}
  return ['status'=>'voted'];
 }
 public function adminList(string $status='pending'):array{
  if(!in_array($status,['pending','approved','rejected','hidden','all'],true))throw new DomainException('invalid_status');
  $sql="SELECT public_id,product_id,seller_id,user_id,rating,title,body,status,verified_purchase,created_at FROM reviews".($status==='all'?'':" WHERE status=?")." ORDER BY created_at ASC LIMIT 200";
  $q=$this->db->prepare($sql);$status==='all'?$q->execute():$q->execute([$status]);return ['items'=>$q->fetchAll()];
 }
 public function moderate(array $c,string $id,array $b):array{
  $new=(string)($b['status']??'');$reason=trim((string)($b['reason']??''));if(!in_array($new,['approved','rejected','hidden'],true))throw new DomainException('invalid_moderation_status');
  $this->db->beginTransaction();try{$q=$this->db->prepare("SELECT id,status FROM reviews WHERE public_id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();if(!$r)throw new DomainException('review_not_found');
   $this->db->prepare("UPDATE reviews SET status=? WHERE id=?")->execute([$new,$r['id']]);
   $this->db->prepare("INSERT INTO review_moderation_audit(review_id,admin_user_id,old_status,new_status,reason) VALUES(?,?,?,?,?)")->execute([$r['id'],(int)$c['sub'],$r['status'],$new,$reason?:null]);
   $this->db->commit();return ['id'=>$id,'status'=>$new];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function sellerRating(string $seller):array{
  $q=$this->db->prepare("SELECT COUNT(*) review_count,ROUND(AVG(rating),2) average_rating FROM reviews WHERE seller_id=? AND status='approved'");$q->execute([$seller]);return ['seller_id'=>$seller,'summary'=>$q->fetch(),'note'=>'seller_id is currently supplied at review submission and is not yet cross-validated against Catalog ownership'];
 }
}
function uuidv4():string{$d=random_bytes(16);$d[6]=chr((ord($d[6])&0x0f)|0x40);$d[8]=chr((ord($d[8])&0x3f)|0x80);return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($d),4));}
