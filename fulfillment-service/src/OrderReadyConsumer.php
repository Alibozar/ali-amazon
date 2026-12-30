<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Fulfillment\Database;
use Alibozar\Fulfillment\AmqpConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$db=Database::connect();
$conn=AmqpConnection::connect('FULFILLMENT');
$ch=$conn->channel();
$ch->exchange_declare('alibozar.events','topic',false,true,false);
$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('fulfillment.order-ready.dlq',false,true,false,false);
$ch->queue_bind('fulfillment.order-ready.dlq','alibozar.events.dlx','#');
$ch->queue_declare('fulfillment.order-ready',false,true,false,false,false,new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
$ch->queue_bind('fulfillment.order-ready','alibozar.events','order.ready_for_fulfillment');
$ch->basic_qos(null,20,null);
$callback=function(AMQPMessage $msg) use($db):void {
 try {
  $e=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR);$id=(string)($e['event_id']??'');$type=(string)($e['event_type']??'');$d=$e['data']??null;$order=(string)(is_array($d)?($d['order_id']??''):'');
  if($id===''||$type!=='order.ready_for_fulfillment'||$order==='')throw new RuntimeException('invalid_order_ready_event');
  $db->beginTransaction();
  $q=$db->prepare('SELECT event_id FROM fulfillment_inbox WHERE event_id=? FOR UPDATE');$q->execute([$id]);
  if(!$q->fetchColumn()){
   $now=gmdate('Y-m-d H:i:s.u');
   $s=$db->prepare("INSERT INTO fulfillment_order_requests(order_id,source_event_id,status,received_at,updated_at) VALUES(?,?,'AWAITING_DELIVERY_DETAILS',?,?) ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at)");$s->execute([$order,$id,$now,$now]);
   $i=$db->prepare('INSERT INTO fulfillment_inbox(event_id,event_type,processed_at) VALUES(?,?,?)');$i->execute([$id,$type,$now]);
   $eventId=bin2hex(random_bytes(16));$payload=['event_id'=>$eventId,'event_type'=>'fulfillment.details_required','occurred_at'=>gmdate(DATE_ATOM),'data'=>['order_id'=>$order,'reason'=>'order_snapshot_has_no_recipient_or_shipping_address']];
   $o=$db->prepare('INSERT INTO fulfillment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');$o->execute([$eventId,$order,'fulfillment.details_required','fulfillment.details_required',json_encode($payload,JSON_THROW_ON_ERROR),$now]);
  }
  $db->commit();$msg->ack();
 }catch(Throwable $x){if($db->inTransaction())$db->rollBack();fwrite(STDERR,'Fulfillment order-ready consumer: '.$x->getMessage().PHP_EOL);$msg->nack(false,false);}
};
$ch->basic_consume('fulfillment.order-ready','fulfillment-order-ready-consumer',false,false,false,false,$callback);
while($ch->is_consuming())$ch->wait();
