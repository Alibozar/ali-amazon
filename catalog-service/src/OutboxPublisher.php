<?php
declare(strict_types=1);
namespace Alibozar\Catalog;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PDO;
final class OutboxPublisher {
 public function __construct(private PDO $db) {}
 public function publish(int $limit=100):int {
  $limit=max(1,min(500,$limit));
  $this->db->beginTransaction();
  try {
   $q=$this->db->prepare("SELECT * FROM catalog_outbox
    WHERE published_at IS NULL AND dead_lettered_at IS NULL
      AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP(6))
      AND (locked_until IS NULL OR locked_until<UTC_TIMESTAMP(6))
    ORDER BY occurred_at LIMIT ? FOR UPDATE SKIP LOCKED");
   $q->bindValue(1,$limit,PDO::PARAM_INT);$q->execute();$rows=$q->fetchAll();
   if(!$rows){$this->db->commit();return 0;}
   $lock=$this->db->prepare("UPDATE catalog_outbox SET locked_until=DATE_ADD(UTC_TIMESTAMP(6),INTERVAL 90 SECOND) WHERE id=?");
   foreach($rows as $r)$lock->execute([$r['id']]);
   $this->db->commit();
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
  $c=null;$ch=null;$n=0;
  try{
   $c=new AMQPStreamConnection(getenv('CATALOG_RABBITMQ_HOST')?:'rabbitmq',(int)(getenv('CATALOG_RABBITMQ_PORT')?:5672),getenv('CATALOG_RABBITMQ_USER')?:'wms',getenv('CATALOG_RABBITMQ_PASSWORD')?:'local_wms_change_me');
   $ch=$c->channel();$ch->exchange_declare('alibozar.events','topic',false,true,false);$ch->confirm_select();
   foreach($rows as $r){
    try{
     $msg=new AMQPMessage($r['payload'],['content_type'=>'application/json','delivery_mode'=>2,'message_id'=>$r['event_id'],'type'=>$r['event_type']]);
     $ch->basic_publish($msg,'alibozar.events',$r['event_type']);$ch->wait_for_pending_acks_returns(5);
     $u=$this->db->prepare("UPDATE catalog_outbox SET published_at=UTC_TIMESTAMP(6),attempts=attempts+1,locked_until=NULL,next_attempt_at=NULL,last_error=NULL WHERE id=? AND published_at IS NULL");
     $u->execute([$r['id']]);$n++;
    }catch(\Throwable $e){
     $u=$this->db->prepare("UPDATE catalog_outbox SET attempts=attempts+1,
      next_attempt_at=CASE WHEN attempts+1>=8 THEN NULL ELSE DATE_ADD(UTC_TIMESTAMP(6),INTERVAL LEAST(3600,POW(2,LEAST(attempts,11))*5) SECOND) END,
      dead_lettered_at=CASE WHEN attempts+1>=8 THEN UTC_TIMESTAMP(6) ELSE NULL END,
      locked_until=NULL,last_error=? WHERE id=? AND published_at IS NULL");
     $u->execute([substr($e->getMessage(),0,1000),$r['id']]);
     if(!$ch->is_open())break;
    }
   }
  }finally{if($ch&&$ch->is_open())$ch->close();if($c)$c->close();}
  return $n;
 }
}
