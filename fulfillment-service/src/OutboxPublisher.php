<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use Alibozar\Fulfillment\AmqpConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PDO;
final class OutboxPublisher {
    public function __construct(private PDO $db) {}
    public function publish(int $limit=100): int {
        $limit=max(1,min(500,$limit));
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT * FROM fulfillment_outbox
                WHERE published_at IS NULL AND dead_lettered_at IS NULL
                  AND (next_attempt_at IS NULL OR next_attempt_at<=UTC_TIMESTAMP(6))
                  AND (locked_until IS NULL OR locked_until<UTC_TIMESTAMP(6))
                ORDER BY occurred_at LIMIT ? FOR UPDATE SKIP LOCKED");
            $q->bindValue(1,$limit,PDO::PARAM_INT); $q->execute(); $rows=$q->fetchAll();
            if(!$rows){$this->db->commit();return 0;}
            $ids=array_column($rows,'id');
            $lock=$this->db->prepare("UPDATE fulfillment_outbox SET locked_until=DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 90 SECOND) WHERE id=?");
            foreach($ids as $id) $lock->execute([$id]);
            $this->db->commit();
        } catch(\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        $connection=null; $channel=null; $published=0;
        try {
            $connection=AmqpConnection::connect('FULFILLMENT');
            $channel=$connection->channel();
            $channel->exchange_declare('alibozar.events','topic',false,true,false);
            $channel->confirm_select();
            foreach($rows as $row) {
                try {
                    $message=new AMQPMessage($row['payload'],[
                        'content_type'=>'application/json','delivery_mode'=>2,
                        'message_id'=>(string)$row['id'],'type'=>$row['event_type']
                    ]);
                    $channel->basic_publish($message,'alibozar.events',$row['routing_key']);
                    $channel->wait_for_pending_acks_returns(5);
                    $done=$this->db->prepare("UPDATE fulfillment_outbox SET published_at=UTC_TIMESTAMP(6), attempts=attempts+1, locked_until=NULL, next_attempt_at=NULL, last_error=NULL WHERE id=? AND published_at IS NULL");
                    $done->execute([$row['id']]); $published++;
                } catch(\Throwable $e) {
                    $fail=$this->db->prepare("UPDATE fulfillment_outbox
                        SET attempts=attempts+1,
                            next_attempt_at=CASE WHEN attempts+1>=8 THEN NULL ELSE DATE_ADD(UTC_TIMESTAMP(6), INTERVAL LEAST(3600, POW(2,LEAST(attempts,11))*5) SECOND) END,
                            dead_lettered_at=CASE WHEN attempts+1>=8 THEN UTC_TIMESTAMP(6) ELSE NULL END,
                            locked_until=NULL,last_error=?
                        WHERE id=? AND published_at IS NULL");
                    $fail->execute([substr($e->getMessage(),0,1000),$row['id']]);
                    // A failed broker channel cannot safely publish remaining rows in this batch.
                    if(!$channel->is_open()) break;
                }
            }
        } finally {
            if($channel && $channel->is_open()) $channel->close();
            if($connection) $connection->close();
        }
        return $published;
    }
}
