<?php
declare(strict_types=1);
final class AnalyticsService {
 private PDO $db; private string $secret; private string $issuer; private string $audience;
 public function __construct(){
  $h=getenv('ANALYTICS_DB_HOST')?:'db';$p=getenv('ANALYTICS_DB_PORT')?:'3306';$n=getenv('ANALYTICS_DB_NAME')?:'alibozar_analytics';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('ANALYTICS_DB_USER')?:'root',getenv('ANALYTICS_DB_PASSWORD')?:'',[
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
  if(($c['role']??'')!=='admin')throw new DomainException('admin_required');
  return $c;
 }
 private function range(string $from,string $to):array{
  $a=DateTimeImmutable::createFromFormat('!Y-m-d',$from);$b=DateTimeImmutable::createFromFormat('!Y-m-d',$to);
  if(!$a||!$b||$a->format('Y-m-d')!==$from||$b->format('Y-m-d')!==$to||$a>$b||$a->diff($b)->days>366)throw new DomainException('invalid_date_range_max_366_days');
  return [$from.' 00:00:00',$to.' 23:59:59.999999'];
 }
 public function ingest(array $b):array{
  $id=trim((string)($b['event_id']??''));$type=trim((string)($b['event_type']??''));$time=(string)($b['occurred_at']??gmdate('Y-m-d H:i:s'));
  $amount=(string)($b['amount']??'0');$qty=(int)($b['quantity']??0);$currency=strtoupper((string)($b['currency']??'UZS'));
  $allowed=['order.created','order.paid','order.cancelled','order.refunded','order.item_sold','customer.registered','product.viewed'];
  if($id===''||strlen($id)>128||!in_array($type,$allowed,true)||!preg_match('/^(0|[1-9][0-9]{0,13})(\.[0-9]{1,2})?$/',$amount)||$qty<0||$qty>1000000||!preg_match('/^[A-Z]{3}$/',$currency))throw new DomainException('invalid_analytics_event');
  $dt=date_create($time);if(!$dt)throw new DomainException('invalid_event_timestamp');
  $payload=json_encode($b,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
  try{$q=$this->db->prepare("INSERT INTO analytics_events(event_id,event_type,order_id,customer_id,seller_id,product_id,quantity,amount,currency,payload,occurred_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
   $q->execute([$id,$type,isset($b['order_id'])?(string)$b['order_id']:null,isset($b['customer_id'])?(int)$b['customer_id']:null,isset($b['seller_id'])?(int)$b['seller_id']:null,isset($b['product_id'])?(string)$b['product_id']:null,$qty,$amount,$currency,$payload,$dt->format('Y-m-d H:i:s.u')]);
  }catch(PDOException $e){if((string)$e->getCode()==='23000')return ['event_id'=>$id,'status'=>'duplicate_ignored'];throw $e;}
  return ['event_id'=>$id,'status'=>'accepted'];
 }
 public function dashboard(string $from,string $to):array{
  [$a,$b]=$this->range($from,$to);
  $q=$this->db->prepare("SELECT COUNT(DISTINCT CASE WHEN event_type IN ('order.created','order.paid') THEN order_id END) orders_count,
   COUNT(DISTINCT CASE WHEN event_type='order.paid' THEN order_id END) paid_orders,
   COALESCE(SUM(CASE WHEN event_type='order.paid' THEN amount ELSE 0 END),0) gross_revenue,
   COALESCE(SUM(CASE WHEN event_type='order.refunded' THEN amount ELSE 0 END),0) refunds,
   COUNT(DISTINCT CASE WHEN event_type='customer.registered' THEN customer_id END) new_customers,
   COUNT(CASE WHEN event_type='product.viewed' THEN 1 END) product_views
   FROM analytics_events WHERE occurred_at BETWEEN ? AND ?");
  $q->execute([$a,$b]);$r=$q->fetch();
  $r['net_revenue']=number_format((float)$r['gross_revenue']-(float)$r['refunds'],2,'.','');
  foreach(['orders_count','paid_orders','new_customers','product_views'] as $k)$r[$k]=(int)$r[$k];
  $r['gross_revenue']=number_format((float)$r['gross_revenue'],2,'.','');$r['refunds']=number_format((float)$r['refunds'],2,'.','');$r['currency']='UZS (event currency values must be normalized before aggregation)';
  return ['period'=>['from'=>$from,'to'=>$to],'kpis'=>$r];
 }
 public function sales(string $from,string $to):array{
  [$a,$b]=$this->range($from,$to);
  $q=$this->db->prepare("SELECT DATE(occurred_at) day,COUNT(DISTINCT order_id) paid_orders,COALESCE(SUM(amount),0) gross_revenue FROM analytics_events WHERE event_type='order.paid' AND occurred_at BETWEEN ? AND ? GROUP BY DATE(occurred_at) ORDER BY day");
  $q->execute([$a,$b]);return ['items'=>$q->fetchAll(),'currency'=>'UZS (normalization required if multiple currencies are ingested)'];
 }
 public function topSellers(string $from,string $to):array{
  [$a,$b]=$this->range($from,$to);
  $q=$this->db->prepare("SELECT seller_id,COUNT(DISTINCT order_id) paid_orders,SUM(amount) gross_sales,SUM(quantity) units FROM analytics_events WHERE event_type='order.item_sold' AND occurred_at BETWEEN ? AND ? AND seller_id IS NOT NULL GROUP BY seller_id ORDER BY gross_sales DESC LIMIT 50");
  $q->execute([$a,$b]);return ['items'=>$q->fetchAll()];
 }
 public function topProducts(string $from,string $to):array{
  [$a,$b]=$this->range($from,$to);
  $q=$this->db->prepare("SELECT product_id,SUM(quantity) units_sold,SUM(amount) gross_sales,COUNT(DISTINCT order_id) orders_count FROM analytics_events WHERE event_type='order.item_sold' AND occurred_at BETWEEN ? AND ? AND product_id IS NOT NULL GROUP BY product_id ORDER BY units_sold DESC LIMIT 50");
  $q->execute([$a,$b]);return ['items'=>$q->fetchAll()];
 }
 public function customers(string $from,string $to):array{
  [$a,$b]=$this->range($from,$to);
  $q=$this->db->prepare("SELECT COUNT(DISTINCT customer_id) active_customers,COUNT(DISTINCT CASE WHEN event_type='customer.registered' THEN customer_id END) new_customers FROM analytics_events WHERE occurred_at BETWEEN ? AND ?");
  $q->execute([$a,$b]);return $q->fetch();
 }
 public function failures():array{$q=$this->db->query("SELECT id,event_id,reason,created_at FROM analytics_ingestion_failures ORDER BY id DESC LIMIT 100");return ['items'=>$q->fetchAll()];}
}
