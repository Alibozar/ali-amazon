<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Database.php';
require __DIR__.'/ReservationService.php';
use Alibozar\Wms\Database;
use Alibozar\Wms\ReservationService;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

$db=Database::connect();
$service=new ReservationService($db,(int)(getenv('WMS_RESERVATION_TTL_MINUTES')?:15));
$conn=new AMQPStreamConnection(getenv('WMS_RABBITMQ_HOST')?:'rabbitmq',(int)(getenv('WMS_RABBITMQ_PORT')?:5672),'/',getenv('WMS_RABBITMQ_USER')?:'wms',getenv('WMS_RABBITMQ_PASSWORD')?:'local_wms_change_me');
$ch=$conn->channel(); $ch->exchange_declare('alibozar.events','topic',false,true,false);
$ch->exchange_declare('alibozar.events.dlx','topic',false,true,false);
$ch->queue_declare('wms.integration.events.dlq',false,true,false,false); $ch->queue_bind('wms.integration.events.dlq','alibozar.events.dlx','#');
$ch->queue_declare('wms.integration.events',false,true,false,false,false,new PhpAmqpLib\Wire\AMQPTable(['x-dead-letter-exchange'=>'alibozar.events.dlx']));
foreach(['wms.reservation.create_requested','wms.reservation.commit_requested','wms.reservation.release_requested'] as $key) $ch->queue_bind('wms.integration.events','alibozar.events',$key);
$ch->basic_qos(null,10,null);

$callback=function(AMQPMessage $msg) use($db,$service): void {
  $eventId=''; $type=''; $order=''; $data=[];
  try {
    $e=json_decode($msg->getBody(),true,512,JSON_THROW_ON_ERROR);
    $eventId=(string)($e['event_id']??''); $type=(string)($e['event_type']??''); $data=$e['data']??[];
    if($eventId===''||!is_array($data)) throw new RuntimeException('invalid_event_envelope');
    $q=$db->prepare('SELECT result_event_id FROM wms_command_results WHERE command_event_id=?'); $q->execute([$eventId]);
    if($q->fetchColumn()) { $msg->ack(); return; }
    $order=(string)($data['order_id']??'');
    if($order==='') throw new RuntimeException('order_id_required');

    if($type==='wms.reservation.create_requested') {
      $items=$data['items']??[];
      if(!is_array($items)||count($items)<1||count($items)>100) throw new RuntimeException('items_must_contain_1_to_100_lines');
      $reservations=[];
      try {
        foreach(array_values($items) as $index=>$item) {
          if(!is_array($item)) throw new RuntimeException('invalid_inventory_line');
          $variant=(string)($item['variant_id']??''); $warehouse=(string)($item['warehouse_id']??''); $qty=(int)($item['quantity']??0);
          if($variant===''||$qty<1) throw new RuntimeException('invalid_inventory_line');
          $strategy=(string)($item['allocation_strategy']??'FIFO');
          if(($item['allocation_mode']??'single')==='multi') {
            $allowed=$item['warehouse_candidates']??[]; if(!is_array($allowed)||count($allowed)<1||count($allowed)>50) throw new RuntimeException('valid_warehouse_candidates_required');
            $group=$service->reserveAcrossWarehouses($variant,$qty,$order,'saga:'.$eventId.':'.$index,$strategy,$warehouse!==''?$warehouse:null,$allowed);
            foreach($group['reservations'] as $r) $reservations[]=$r;
          } else {
            if($warehouse==='') throw new RuntimeException('warehouse_id_required_for_single_allocation');
            $r=$service->reserve($variant,$warehouse,$qty,$order,'saga:'.$eventId.':'.$index,$strategy);
            $reservations[]=['reservation_id'=>$r['id'],'variant_id'=>$variant,'warehouse_id'=>$warehouse,'quantity'=>$qty];
          }
        }
        $resultType='wms.reservation.created';
        $payload=['order_id'=>$order,'reservations'=>$reservations,'customer_id'=>$data['customer_id']??null,'amount'=>$data['amount']??null,'currency'=>$data['currency']??'UZS'];
      } catch(Throwable $lineError) {
        $failedCompensations=[];
        foreach($reservations as $r) {
          $reservationId=(string)($r['reservation_id']??'');
          if($reservationId==='') continue;
          try { $service->release($reservationId); }
          catch(Throwable $releaseError) { $failedCompensations[]=$reservationId; }
        }
        if($failedCompensations) {
          throw new RuntimeException('multi_warehouse_compensation_failed:'.implode(',',$failedCompensations),0,$lineError);
        }
        throw $lineError;
      }
    } elseif($type==='wms.reservation.commit_requested'||$type==='wms.reservation.release_requested') {
      $ids=$data['reservation_ids']??(isset($data['reservation_id'])?[$data['reservation_id']]:[]);
      if(!is_array($ids)||count($ids)<1||count($ids)>100) throw new RuntimeException('reservation_ids_required');
      $done=[];
      foreach($ids as $id) {
        $r=$type==='wms.reservation.commit_requested'?$service->commit((string)$id):$service->release((string)$id);
        $done[]=['reservation_id'=>(string)$id,'status'=>$r['status']??'unknown'];
      }
      $resultType=$type==='wms.reservation.commit_requested'?'wms.reservation.committed':'wms.reservation.released';
      $payload=['order_id'=>$order,'reservations'=>$done,'reason'=>$data['reason']??null];
    } else throw new RuntimeException('unsupported_command');

    $db->beginTransaction();
    $q=$db->prepare('SELECT result_event_id FROM wms_command_results WHERE command_event_id=? FOR UPDATE'); $q->execute([$eventId]);
    if(!$q->fetchColumn()) {
      $outType=$resultType;
      $out=$db->prepare('INSERT INTO event_outbox(event_type,payload,created_at) VALUES(?,?,UTC_TIMESTAMP(6))');
      $out->execute([$outType,json_encode($payload,JSON_THROW_ON_ERROR)]);
      $outId=(int)$db->lastInsertId();
      $db->prepare('INSERT INTO wms_command_results(command_event_id,result_event_id,result_event_type,created_at) VALUES(?,?,?,UTC_TIMESTAMP(6))')->execute([$eventId,$outId,$outType]);
      $db->prepare('INSERT INTO wms_command_inbox(event_id,event_type,processed_at) VALUES(?,?,UTC_TIMESTAMP(6))')->execute([$eventId,$type]);
    }
    $db->commit(); $msg->ack();
  } catch(Throwable $ex) {
    if($db->inTransaction()) $db->rollBack();
    fwrite(STDERR,'WMS command failed: '.$ex->getMessage().PHP_EOL);
    // Emit deterministic business rejection through the outbox; never publish directly.
    if($eventId!==''&&$order!==''&&in_array($type,['wms.reservation.create_requested','wms.reservation.commit_requested','wms.reservation.release_requested'],true)) {
      try {
        $db->beginTransaction();
        $q=$db->prepare('SELECT result_event_id FROM wms_command_results WHERE command_event_id=? FOR UPDATE'); $q->execute([$eventId]);
        if(!$q->fetchColumn()) {
          $reason=$ex->getMessage();
          $compensationFailed=$type==='wms.reservation.create_requested' && str_starts_with($reason,'multi_warehouse_compensation_failed:');
          $resultType=$compensationFailed?'wms.reservation.compensation_failed':match($type){'wms.reservation.create_requested'=>'wms.reservation.rejected','wms.reservation.commit_requested'=>'wms.reservation.commit_failed',default=>'wms.reservation.release_failed'};
          $failedIds=[];
          if($compensationFailed) { $raw=substr($reason,strlen('multi_warehouse_compensation_failed:')); $failedIds=array_values(array_filter(explode(',',$raw))); }
          $payload=['order_id'=>$order,'reservation_id'=>$data['reservation_id']??null,'reservation_ids'=>$failedIds,'reason'=>substr($reason,0,180)];
          $db->prepare('INSERT INTO event_outbox(event_type,payload,created_at) VALUES(?,?,UTC_TIMESTAMP(6))')->execute([$resultType,json_encode($payload,JSON_THROW_ON_ERROR)]);
          $outId=(int)$db->lastInsertId();
          $db->prepare('INSERT INTO wms_command_results(command_event_id,result_event_id,result_event_type,created_at) VALUES(?,?,?,UTC_TIMESTAMP(6))')->execute([$eventId,$outId,$resultType]);
          $db->prepare('INSERT INTO wms_command_inbox(event_id,event_type,processed_at) VALUES(?,?,UTC_TIMESTAMP(6))')->execute([$eventId,$type]);
        }
        $db->commit(); $msg->ack(); return;
      } catch(Throwable $persistError) { if($db->inTransaction()) $db->rollBack(); fwrite(STDERR,'WMS result persistence failed: '.$persistError->getMessage().PHP_EOL); }
    }
    $msg->nack(false,false);
  }
};
$ch->basic_consume('wms.integration.events','wms-integration-consumer',false,false,false,false,$callback);
while($ch->is_consuming()) $ch->wait();
