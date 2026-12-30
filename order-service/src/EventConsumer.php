<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Database.php';
use Alibozar\Order\Database;
use Alibozar\Order\AmqpConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$db=Database::connect();
$conn=AmqpConnection::connect('ORDER');
$ch=$conn->channel(); $ch->exchange_declare('alibozar.events','topic',false,true,false);
$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('order.lifecycle.dlq',false,true,false,false); $ch->queue_bind('order.lifecycle.dlq','alibozar.events.dlx','#');
$ch->queue_declare('order.lifecycle.events',false,true,false,false,false,new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
$keys=['order.inventory.rejected','order.payment.succeeded','order.payment.failed','order.payment.compensation_required','order.payment.refunded','order.ready_for_fulfillment','order.manual_review_required'];
foreach($keys as $key) $ch->queue_bind('order.lifecycle.events','alibozar.events',$key);
$ch->basic_qos(null,20,null);

$callback=function(AMQPMessage $msg) use($db): void {
  try {
    $event=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR);
    $eventId=(string)($event['event_id']??''); $type=(string)($event['event_type']??''); $data=$event['data']??null;
    if($eventId===''||!is_array($data)) throw new RuntimeException('invalid_event_envelope');
    $orderId=(string)($data['order_id']??''); if($orderId==='') throw new RuntimeException('order_id_required');
    $map=[
      'order.inventory.rejected'=>'REJECTED',
      'order.payment.succeeded'=>'PAYMENT_SUCCEEDED',
      'order.payment.failed'=>'PAYMENT_FAILED',
      'order.payment.compensation_required'=>'COMPENSATION_REQUIRED',
      'order.payment.refunded'=>'REFUNDED',
      'order.ready_for_fulfillment'=>'READY_FOR_FULFILLMENT',
      'order.manual_review_required'=>'MANUAL_REVIEW'
    ];
    if(!isset($map[$type])) throw new RuntimeException('unsupported_order_event');
    $db->beginTransaction();
    $in=$db->prepare('SELECT event_id FROM order_inbox WHERE event_id=? FOR UPDATE'); $in->execute([$eventId]);
    if($in->fetchColumn()) { $db->commit(); $msg->ack(); return; }
    $q=$db->prepare('SELECT id,status FROM orders WHERE id=? FOR UPDATE'); $q->execute([$orderId]); $order=$q->fetch();
    if(!$order) throw new RuntimeException('order_not_found');
    $next=$map[$type]; $current=(string)$order['status'];
    $terminal=['REJECTED','PAYMENT_FAILED','REFUNDED','CANCELLED'];
    if(!in_array($current,$terminal,true) && $current!==$next) {
      $db->prepare('UPDATE orders SET status=?,version=version+1,updated_at=UTC_TIMESTAMP(6) WHERE id=?')->execute([$next,$orderId]);
      $db->prepare('INSERT INTO order_status_history(order_id,from_status,to_status,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP(6))')
        ->execute([$orderId,$current,$next,$type]);
    }
    $db->prepare('INSERT INTO order_inbox(event_id,event_type,processed_at) VALUES(?,?,UTC_TIMESTAMP(6))')->execute([$eventId,$type]);
    $db->commit(); $msg->ack();
  } catch(Throwable $e) {
    if($db->inTransaction()) $db->rollBack();
    fwrite(STDERR,'Order lifecycle event failed: '.$e->getMessage().PHP_EOL);
    $msg->nack(false,false);
  }
};
$ch->basic_consume('order.lifecycle.events','order-lifecycle-consumer',false,false,false,false,$callback);
while($ch->is_consuming()) $ch->wait();
