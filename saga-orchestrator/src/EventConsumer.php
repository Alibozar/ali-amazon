<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Alibozar\Saga\Database;
use Alibozar\Saga\AmqpConnection;
use Alibozar\Saga\SagaOrchestrator;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$db=Database::connect(); $handler=new SagaOrchestrator($db);
$c=AmqpConnection::connect('SAGA');
$ch=$c->channel(); $ch->exchange_declare('alibozar.events','topic',false,true,false);
$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('saga.orchestrator.dlq',false,true,false,false);
$ch->queue_bind('saga.orchestrator.dlq','alibozar.events.dlx','#');
$ch->queue_declare('saga.orchestrator',false,true,false,false,false,
    new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
foreach(['order.inventory_reservation_requested','wms.reservation.*','payment.*'] as $key) $ch->queue_bind('saga.orchestrator','alibozar.events',$key);
$ch->basic_qos(null,1,null);
$ch->basic_consume('saga.orchestrator','',false,false,false,false,function(AMQPMessage $msg) use($handler,$ch) {
    try { $event=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR); $handler->handle($event); $ch->basic_ack($msg->getDeliveryTag()); }
    catch(Throwable $e) { error_log('Saga event failed: '.$e->getMessage()); $ch->basic_nack($msg->getDeliveryTag(),false,false); }
});
while($ch->is_consuming()) $ch->wait();
