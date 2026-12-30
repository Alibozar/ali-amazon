<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$h=getenv('SHIPPING_DB_HOST')?:'db';$p=getenv('SHIPPING_DB_PORT')?:'3306';$n=getenv('SHIPPING_DB_NAME')?:'alibozar_shipping';
$db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",getenv('SHIPPING_DB_USER')?:'root',getenv('SHIPPING_DB_PASSWORD')?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$conn=new PhpAmqpLib\Connection\AMQPStreamConnection(getenv('SHIPPING_RABBITMQ_HOST')?:'rabbitmq',(int)(getenv('SHIPPING_RABBITMQ_PORT')?:5672),getenv('SHIPPING_RABBITMQ_USER')?:'wms',getenv('SHIPPING_RABBITMQ_PASSWORD')?:'local_wms_change_me');
$ch=$conn->channel();$ch->exchange_declare('alibozar.events','topic',false,true,false);$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('shipping.fulfillment.dlq',false,true,false,false);$ch->queue_bind('shipping.fulfillment.dlq','alibozar.events.dlx','#');
$ch->queue_declare('shipping.fulfillment-events',false,true,false,false,false,new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
$ch->queue_bind('shipping.fulfillment-events','alibozar.events','fulfillment.created');
$ch->queue_bind('shipping.fulfillment-events','alibozar.events','fulfillment.shipment.created');$ch->basic_qos(null,20,null);
$callback=function(PhpAmqpLib\Message\AMQPMessage $msg)use($db):void{
 try{
  $e=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR);$id=(string)($e['event_id']??'');$type=(string)($e['event_type']??'');$d=$e['data']??null;
  if($id===''||!is_array($d))throw new RuntimeException('invalid_fulfillment_event');
  if($type==='fulfillment.created'){
   $ful=(string)($d['fulfillment_id']??'');$order=(string)($d['order_id']??'');if($ful===''||$order==='')throw new RuntimeException('invalid_fulfillment_created_event');
   $db->beginTransaction();$q=$db->prepare('SELECT event_id FROM shipping_inbox WHERE event_id=? FOR UPDATE');$q->execute([$id]);
   if(!$q->fetchColumn()){$now=gmdate('Y-m-d H:i:s.u');$s=$db->prepare("INSERT INTO shipping_fulfillment_events(event_id,fulfillment_id,order_id,integration_status,details,received_at) VALUES(?,?,?,'AWAITING_SPLIT_SHIPMENTS',?,?)");$s->execute([$id,$ful,$order,json_encode(['reason'=>'split shipment plan is required before delivery jobs can be created'],JSON_THROW_ON_ERROR),$now]);$i=$db->prepare('INSERT INTO shipping_inbox(event_id,event_type,processed_at) VALUES(?,?,?)');$i->execute([$id,$type,$now]);}
   $db->commit();$msg->ack();return;
  }
  if($type!=='fulfillment.shipment.created')throw new RuntimeException('unsupported_fulfillment_event');
  $shipment=(string)($d['shipment_id']??'');$ful=(string)($d['fulfillment_id']??'');$order=(string)($d['order_id']??'');$warehouse=(string)($d['warehouse_id']??'');
  if($shipment===''||$ful===''||$order===''||$warehouse==='')throw new RuntimeException('invalid_fulfillment_shipment_event');
  $dest=$d['destination']??null;$items=$d['items']??null;$customer=(int)($d['customer_id']??0);$method=(string)($d['shipping_method']??'standard');$total=isset($d['order_total'])?(float)$d['order_total']:null;
  $weight=0.0;$weightKnown=is_array($items)&&count($items)>0;
  if($weightKnown){foreach($items as $line){if(!isset($line['weight_kg'])||!is_numeric($line['weight_kg'])){$weightKnown=false;break;}$weight+=(float)$line['weight_kg']*(int)($line['quantity']??0);}}
  $region=is_array($dest)?trim((string)($dest['region']??'')):'';$city=is_array($dest)?trim((string)($dest['city']??'')):'';
  $street=is_array($dest)?trim((string)($dest['street_address']??$dest['address_line']??'')):'';$recipient=trim((string)($d['recipient_name']??''));$phone=trim((string)($d['recipient_phone']??''));
  $status='AWAITING_DELIVERY_DETAILS';$reason='recipient, address, or customer identity is incomplete';$jobId=null;$fee=null;$tracking=null;
  if($customer>0&&$region!==''&&$city!==''&&$street!==''&&$recipient!==''&&$phone!==''&&$total!==null&&$total>=0&&$weightKnown){
   $r=$db->prepare('SELECT dr.base_fee,dr.per_kg_fee,dr.free_from,dm.code FROM delivery_rates dr JOIN delivery_methods dm ON dm.id=dr.method_id JOIN delivery_zones dz ON dz.id=dr.zone_id WHERE dm.code=? AND dm.active=1 AND dr.active=1 AND dz.region=? AND dz.city=? AND dz.active=1 LIMIT 1');$r->execute([$method,$region,$city]);$rate=$r->fetch();
   if($rate){$fee=($rate['free_from']!==null&&$total>=(float)$rate['free_from'])?0.0:round((float)$rate['base_fee']+(float)$rate['per_kg_fee']*$weight,2);$jobId=null;$tracking='ABTRK-'.strtoupper(bin2hex(random_bytes(8)));$status='DELIVERY_JOB_CREATED';$reason='';}
   else{$status='AWAITING_DELIVERY_QUOTE';$reason='no active delivery rate for method and destination';}
  }elseif(!$weightKnown){$status='AWAITING_WEIGHT_DATA';$reason='shipment item weight is missing';}
  $db->beginTransaction();$q=$db->prepare('SELECT event_id FROM shipping_inbox WHERE event_id=? FOR UPDATE');$q->execute([$id]);
  if(!$q->fetchColumn()){
   if($status==='DELIVERY_JOB_CREATED'){
    $ins=$db->prepare("INSERT INTO delivery_jobs(public_id,fulfillment_id,fulfillment_shipment_id,order_id,customer_id,method_code,recipient_name,recipient_phone,region,city,street_address,delivery_note,weight_kg,fee,currency,status,tracking_number,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'created',?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)");
    $ins->execute([self_uuid(),$ful,$shipment,$order,$customer,$method,$recipient,$phone,$region,$city,$street,isset($dest['delivery_note'])?(string)$dest['delivery_note']:null,number_format($weight,3,'.',''),number_format((float)$fee,2,'.',''),(string)($d['currency']??'UZS'),$tracking]);$jobId=(int)$db->lastInsertId();
   }
   $now=gmdate('Y-m-d H:i:s.u');$details=['reason'=>$reason,'weight_kg'=>$weightKnown?$weight:null,'fee'=>$fee,'tracking_number'=>$tracking];
   $ins=$db->prepare('INSERT INTO shipping_shipment_requests(event_id,shipment_id,fulfillment_id,order_id,warehouse_id,integration_status,delivery_job_id,details,received_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)');
   $ins->execute([$id,$shipment,$ful,$order,$warehouse,$status,$jobId,json_encode($details,JSON_THROW_ON_ERROR),$now,$now]);
   $i=$db->prepare('INSERT INTO shipping_inbox(event_id,event_type,processed_at) VALUES(?,?,?)');$i->execute([$id,$type,$now]);
  }
  $db->commit();$msg->ack();
 }catch(Throwable $x){if($db->inTransaction())$db->rollBack();fwrite(STDERR,'Shipping fulfillment consumer: '.$x->getMessage().PHP_EOL);$msg->nack(false,false);}
};
function self_uuid():string{$b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);}
$ch->basic_consume('shipping.fulfillment-events','shipping-fulfillment-consumer',false,false,false,false,$callback);while($ch->is_consuming())$ch->wait();
