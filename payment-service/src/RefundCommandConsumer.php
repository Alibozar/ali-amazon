<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Database.php';
use Alibozar\Payment\Database;
use Alibozar\Payment\AmqpConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$db=Database::connect();
$conn=AmqpConnection::connect('PAYMENT');
$ch=$conn->channel(); $ch->exchange_declare('alibozar.events','topic',false,true,false);
$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('payment.refund.commands.dlq',false,true,false,false); $ch->queue_bind('payment.refund.commands.dlq','alibozar.events.dlx','#');
$ch->queue_declare('payment.refund.commands',false,true,false,false,false,new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
$ch->queue_bind('payment.refund.commands','alibozar.events','payment.refund_requested'); $ch->basic_qos(null,10,null);
$callback=function(AMQPMessage $msg) use($db): void {
 try {
  $e=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR); $eventId=(string)($e['event_id']??''); $d=$e['data']??null;
  if($eventId===''||!is_array($d)) throw new RuntimeException('invalid_event_envelope');
  $intent=(string)($d['payment_intent_id']??''); $order=(string)($d['order_id']??''); $reason=(string)($d['reason']??'SAGA_COMPENSATION');
  if($intent===''||$order===''||$reason==='') throw new RuntimeException('refund_command_missing_fields');
  $db->beginTransaction();
  $q=$db->prepare('SELECT event_id FROM payment_command_inbox WHERE event_id=?'); $q->execute([$eventId]);
  if($q->fetchColumn()) { $db->commit(); $msg->ack(); return; }
  $q=$db->prepare('SELECT * FROM payment_intents WHERE id=? FOR UPDATE'); $q->execute([$intent]); $p=$q->fetch();
  if(!$p || $p['order_id']!==$order) throw new RuntimeException('payment_intent_order_mismatch');
  if($p['status']!=='SUCCEEDED' && $p['status']!=='REFUNDED') throw new RuntimeException('payment_not_captured_or_already_refunded');
  $q=$db->prepare('SELECT id FROM payment_refunds WHERE payment_intent_id=? AND reason=?'); $q->execute([$intent,$reason]); $existing=$q->fetchColumn();
  if(!$existing) {
   $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128); $h=bin2hex($b); $rid=substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
   $i=$db->prepare("INSERT INTO payment_refunds(id,payment_intent_id,order_id,amount,currency,reason,status,requested_event_id,created_at,updated_at) VALUES(?,?,?,?,?,?, 'pending_provider',?,?,?)");
   $now=gmdate('Y-m-d H:i:s.u'); $i->execute([$rid,$intent,$order,$p['amount'],$p['currency'],$reason,$eventId,$now,$now]);
  }
  $db->prepare('INSERT INTO payment_command_inbox(event_id,event_type,processed_at) VALUES(?,?,UTC_TIMESTAMP(6))')->execute([$eventId,'payment.refund_requested']);
  $db->commit();
  fwrite(STDOUT,'refund queued for operator/provider confirmation; event_id='.$eventId.PHP_EOL); $msg->ack();
 } catch(Throwable $x) { if($db->inTransaction()) $db->rollBack(); fwrite(STDERR,'refund command failed: '.$x->getMessage().PHP_EOL); $msg->nack(false,false); }
};
$ch->basic_consume('payment.refund.commands','payment-refund-consumer',false,false,false,false,$callback);
while($ch->is_consuming()) $ch->wait();
