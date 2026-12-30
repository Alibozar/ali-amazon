<?php
declare(strict_types=1);

final class FinanceService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('FINANCE_DB_HOST')?:'db';$p=getenv('FINANCE_DB_PORT')?:'3306';$n=getenv('FINANCE_DB_NAME')?:'alibozar_finance';$u=getenv('FINANCE_DB_USER')?:'root';$pw=getenv('FINANCE_DB_PASSWORD')?:'';
  $this->db=new PDO("mysql:host={$h};port={$p};dbname={$n};charset=utf8mb4",$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $this->secret=getenv('JWT_SECRET')?:'';if(strlen($this->secret)<32)throw new RuntimeException('JWT_SECRET configuration error',500);
  $this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->audience=getenv('JWT_AUDIENCE')?:'alibozar-api';
 }
 public function authenticate(string $jwt):array{
  $p=explode('.',$jwt);if(count($p)!==3)throw new RuntimeException('unauthorized',401);
  $head=json_decode($this->dec($p[0]),true);$c=json_decode($this->dec($p[1]),true);
  if(!is_array($head)||($head['alg']??'')!=='HS256'||($head['typ']??'')!=='JWT'||!is_array($c))throw new RuntimeException('unauthorized',401);
  $sig=rtrim(strtr(base64_encode(hash_hmac('sha256',$p[0].'.'.$p[1],$this->secret,true)),'+/','-_'),'=');
  if(!hash_equals($sig,$p[2])||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->audience||(int)($c['exp']??0)<=time()||(int)($c['nbf']??0)>time())throw new RuntimeException('unauthorized',401);
  return $c;
 }
 private function dec(string $s):string{$s=strtr($s,'-_','+/');return base64_decode($s.str_repeat('=',(4-strlen($s)%4)%4),true)?:'';}
 private function sellerId(array $c):int{
  if(($c['role']??'')!=='seller')throw new RuntimeException('seller_role_required',403);
  $q=$this->db->prepare("SELECT seller_user_id FROM seller_accounts WHERE seller_user_id=? AND status='active'");$q->execute([(int)$c['sub']]);$r=$q->fetch();
  if(!$r)throw new RuntimeException('seller_finance_account_not_found',404);return (int)$r['seller_user_id'];
 }
 private function money(mixed $v):string{
  $s=(string)$v;if(!preg_match('/^(0|[1-9][0-9]{0,11})(\\.[0-9]{1,2})?$/',$s))throw new DomainException('invalid_money_amount');
  $parts=explode('.',$s,2);return $parts[0].'.'.str_pad($parts[1]??'',2,'0');
 }
 public function recordSale(array $b):array{
  $seller=(int)($b['seller_user_id']??0);$order=trim((string)($b['order_id']??''));$amount=$this->money($b['gross_amount']??'');
  $category=trim((string)($b['category_id']??''));
  if($seller<1||$order===''||strlen($order)>100)throw new DomainException('seller_user_id_and_order_id_required');
  $policy=$this->db->prepare("SELECT commission_percent FROM commission_policies WHERE (seller_user_id=? OR seller_user_id IS NULL) AND (category_id=? OR category_id IS NULL) AND active=1 ORDER BY seller_user_id IS NOT NULL DESC, category_id IS NOT NULL DESC LIMIT 1");
  $policy->execute([$seller,$category?:null]);$p=$policy->fetch();if(!$p)throw new DomainException('commission_policy_not_found');
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT id FROM sales WHERE order_id=? AND seller_user_id=?");$q->execute([$order,$seller]);if($q->fetch())throw new DomainException('sale_already_recorded');
   $this->db->prepare("INSERT INTO seller_accounts(seller_user_id,status) VALUES(?,'active') ON DUPLICATE KEY UPDATE seller_user_id=VALUES(seller_user_id)")->execute([$seller]);
   $this->db->prepare("INSERT INTO sales(order_id,seller_user_id,category_id,gross_amount,commission_percent,currency) VALUES(?,?,?,?,?,'UZS')")->execute([$order,$seller,$category?:null,$amount,$p['commission_percent']]);
   $saleId=(int)$this->db->lastInsertId();
   $this->db->prepare("INSERT INTO finance_ledger(seller_user_id,entry_type,reference_type,reference_id,credit_amount,debit_amount,currency,note) VALUES(?,'sale','sale',?,?,0,'UZS','Seller gross sale')")->execute([$seller,$saleId,$amount]);
   $this->db->prepare("INSERT INTO finance_ledger(seller_user_id,entry_type,reference_type,reference_id,credit_amount,debit_amount,currency,note) VALUES(?,'commission','sale',?,0,ROUND(?*?/100,2),'UZS','Marketplace commission')")->execute([$seller,$saleId,$amount,$p['commission_percent']]);
   $this->db->commit();return ['sale_id'=>$saleId,'order_id'=>$order,'seller_user_id'=>$seller,'gross_amount'=>$amount,'commission_percent'=>$p['commission_percent'],'currency'=>'UZS','status'=>'recorded'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function setPolicy(array $b):array{
  $seller=isset($b['seller_user_id'])?(int)$b['seller_user_id']:null;$category=isset($b['category_id'])?trim((string)$b['category_id']):null;
  $percent=(string)($b['commission_percent']??'');if(!preg_match('/^(0|[1-9][0-9]?)(\\.[0-9]{1,2})?$/',$percent)||(float)$percent>100)throw new DomainException('commission_percent_must_be_between_0_and_100');
  $active=isset($b['active'])?(int)(bool)$b['active']:1;
  $this->db->prepare("INSERT INTO commission_policies(seller_user_id,category_id,commission_percent,active) VALUES(?,?,?,?)")->execute([$seller,$category?:null,$percent,$active]);
  return ['policy_id'=>(int)$this->db->lastInsertId(),'seller_user_id'=>$seller,'category_id'=>$category,'commission_percent'=>$percent,'active'=>(bool)$active];
 }
 public function policies():array{$q=$this->db->query("SELECT id,seller_user_id,category_id,commission_percent,active,created_at FROM commission_policies ORDER BY id DESC");return ['items'=>$q->fetchAll()];}
 public function summary(array $c):array{
  $id=$this->sellerId($c);$q=$this->db->prepare("SELECT COALESCE(SUM(credit_amount-debit_amount),0) AS balance,COALESCE(SUM(CASE WHEN entry_type='sale' THEN credit_amount ELSE 0 END),0) AS gross_sales,COALESCE(SUM(CASE WHEN entry_type='commission' THEN debit_amount ELSE 0 END),0) AS commission FROM finance_ledger WHERE seller_user_id=?");$q->execute([$id]);$r=$q->fetch();
  $q=$this->db->prepare("SELECT COALESCE(SUM(amount),0) AS pending_payout FROM payout_requests WHERE seller_user_id=? AND status IN ('pending','approved')");$q->execute([$id]);$r['pending_payout']=$q->fetchColumn();$r['seller_user_id']=$id;$r['currency']='UZS';return $r;
 }
 public function ledger(array $c,array $query):array{
  $id=$this->sellerId($c);$page=max(1,(int)($query['page']??1));$limit=min(100,max(1,(int)($query['limit']??25)));$off=($page-1)*$limit;
  $q=$this->db->prepare("SELECT id,entry_type,reference_type,reference_id,credit_amount,debit_amount,currency,note,created_at FROM finance_ledger WHERE seller_user_id=? ORDER BY id DESC LIMIT {$limit} OFFSET {$off}");$q->execute([$id]);return ['items'=>$q->fetchAll(),'page'=>$page,'limit'=>$limit];
 }
 public function requestPayout(array $c,array $b):array{
  $id=$this->sellerId($c);$amount=$this->money($b['amount']??'');if((float)$amount<=0)throw new DomainException('payout_amount_must_be_positive');
  $bank=trim((string)($b['bank_account_ref']??''));if($bank===''||strlen($bank)>190)throw new DomainException('bank_account_ref_required');
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT COALESCE(SUM(credit_amount-debit_amount),0) FROM finance_ledger WHERE seller_user_id=? FOR UPDATE");$q->execute([$id]);$balance=(float)$q->fetchColumn();
   $q=$this->db->prepare("SELECT COALESCE(SUM(amount),0) FROM payout_requests WHERE seller_user_id=? AND status IN ('pending','approved')");$q->execute([$id]);$reserved=(float)$q->fetchColumn();
   if($balance-$reserved<(float)$amount)throw new DomainException('insufficient_available_balance');
   $this->db->prepare("INSERT INTO payout_requests(seller_user_id,amount,currency,bank_account_ref,status) VALUES(?,?,'UZS',?,'pending')")->execute([$id,$amount,$bank]);
   $pid=(int)$this->db->lastInsertId();$this->db->commit();return ['payout_id'=>$pid,'amount'=>$amount,'currency'=>'UZS','status'=>'pending'];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function payouts(array $c,array $query):array{
  $id=$this->sellerId($c);$q=$this->db->prepare("SELECT id,amount,currency,status,bank_account_ref,admin_note,created_at,settled_at FROM payout_requests WHERE seller_user_id=? ORDER BY id DESC LIMIT 100");$q->execute([$id]);return ['items'=>$q->fetchAll()];
 }
 public function settlePayout(int $id,array $admin,array $b):array{
  $action=(string)($b['action']??'');$note=trim((string)($b['note']??''));if(!in_array($action,['approve','reject','settle'],true))throw new DomainException('invalid_payout_action');
  $this->db->beginTransaction();
  try{
   $q=$this->db->prepare("SELECT * FROM payout_requests WHERE id=? FOR UPDATE");$q->execute([$id]);$p=$q->fetch();if(!$p)throw new RuntimeException('payout_not_found',404);
   if($p['status']!=='pending'&&$action!=='settle')throw new DomainException('payout_not_pending');
   if($action==='approve'){$status='approved';}
   elseif($action==='reject'){$status='rejected';}
   else{if($p['status']!=='approved')throw new DomainException('payout_must_be_approved_first');$status='settled';}
   $this->db->prepare("UPDATE payout_requests SET status=?,admin_note=?,reviewed_by=?,settled_at=IF(?='settled',UTC_TIMESTAMP(),settled_at) WHERE id=?")->execute([$status,$note?:null,(int)$admin['sub'],$status,$id]);
   if($status==='settled')$this->db->prepare("INSERT INTO finance_ledger(seller_user_id,entry_type,reference_type,reference_id,credit_amount,debit_amount,currency,note) VALUES(?,'payout','payout',?,0,?,'UZS','Seller payout settled')")->execute([(int)$p['seller_user_id'],$id,$p['amount']]);
   $this->db->commit();return ['payout_id'=>$id,'status'=>$status];
  }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 public function report(array $query):array{
  $q=$this->db->query("SELECT COUNT(*) AS sale_count,COALESCE(SUM(gross_amount),0) AS gross_sales,COALESCE(SUM(gross_amount*commission_percent/100),0) AS commission_total FROM sales");
  $r=$q->fetch();$q=$this->db->query("SELECT status,COUNT(*) AS count,COALESCE(SUM(amount),0) AS amount FROM payout_requests GROUP BY status");$r['payouts']=$q->fetchAll();$r['currency']='UZS';return $r;
 }
}
