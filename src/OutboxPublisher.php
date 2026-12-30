<?php
declare(strict_types=1);
namespace Alibozar\Wms;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PDO;
use Throwable;

final class OutboxPublisher
{
    public function __construct(private PDO $db) {}

    public function publish(int $limit=100): int
    {
        $host=getenv('WMS_RABBITMQ_HOST')?:'rabbitmq';
        $port=(int)(getenv('WMS_RABBITMQ_PORT')?:5672);
        $user=getenv('WMS_RABBITMQ_USER')?:'wms';
        $pass=getenv('WMS_RABBITMQ_PASSWORD')?:'local_wms_change_me';
        $conn=new AMQPStreamConnection($host,$port,'/',$user,$pass, false,'AMQPLAIN',null,'en_US',3.0,3.0,null,false,5);
        $ch=$conn->channel();
        $ch->confirm_select();
        $ch->exchange_declare('alibozar.events','topic',false,true,false);
        $published=0;
        try {
            // Claim rows in a short transaction; publish outside DB transaction.
            $this->db->beginTransaction();
            $q=$this->db->prepare("SELECT id,event_type,payload FROM event_outbox
                WHERE published_at IS NULL AND attempts < 20
                ORDER BY id LIMIT ? FOR UPDATE SKIP LOCKED");
            $q->bindValue(1,max(1,min(500,$limit)),PDO::PARAM_INT); $q->execute();
            $rows=$q->fetchAll();
            $claim=$this->db->prepare('UPDATE event_outbox SET attempts=attempts+1 WHERE id=?');
            foreach($rows as $row) $claim->execute([$row['id']]);
            $this->db->commit();

            foreach($rows as $row) {
                try {
                    $routingKey=str_replace('_','.',$row['event_type']);
                    $body=json_encode(['event_id'=>(string)$row['id'],'event_type'=>$row['event_type'],
                        'occurred_at'=>gmdate('c'),'data'=>json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR)],
                        JSON_THROW_ON_ERROR);
                    $msg=new AMQPMessage($body,['content_type'=>'application/json','delivery_mode'=>2,
                        'message_id'=>(string)$row['id'],'type'=>$row['event_type'],
                        'timestamp'=>time()]);
                    $ch->basic_publish($msg,'alibozar.events',$routingKey);
                    $ch->wait_for_pending_acks_returns(5);
                    $u=$this->db->prepare('UPDATE event_outbox SET published_at=UTC_TIMESTAMP(),last_error=NULL WHERE id=? AND published_at IS NULL');
                    $u->execute([$row['id']]); $published++;
                } catch(Throwable $e) {
                    $u=$this->db->prepare('UPDATE event_outbox SET last_error=? WHERE id=? AND published_at IS NULL');
                    $u->execute([substr($e->getMessage(),0,950),$row['id']]);
                }
            }
        } finally {
            $ch->close(); $conn->close();
        }
        return $published;
    }
}
