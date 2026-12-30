<?php
declare(strict_types=1);
namespace Alibozar\Saga;
use PDO;
use RuntimeException;
final class SagaOrchestrator {
    public function __construct(private PDO $db) {}

    public function handle(array $event): void {
        $eventId=(string)($event['event_id']??'');
        $type=(string)($event['event_type']??'');
        $data=$event['data']??null;
        if($eventId==='' || $type==='' || !is_array($data)) throw new RuntimeException('invalid_event_envelope');

        $this->db->beginTransaction();
        try {
            $in=$this->db->prepare('INSERT INTO saga_inbox(event_id,event_type,processed_at) VALUES(?,?,?)');
            try { $in->execute([$eventId,$type,gmdate('Y-m-d H:i:s.u')]); }
            catch(\PDOException $e) {
                if((string)$e->getCode()==='23000') { $this->db->rollBack(); return; }
                throw $e;
            }

            if($type==='order.inventory_reservation_requested') {
                $orderId=(string)($data['order_id']??'');
                if($orderId==='') throw new RuntimeException('order_id_required');
                $q=$this->db->prepare('SELECT * FROM sagas WHERE order_id=? FOR UPDATE'); $q->execute([$orderId]); $s=$q->fetch();
                if(!$s) {
                    $sagaId=self::uuid(); $now=gmdate('Y-m-d H:i:s.u');
                    $i=$this->db->prepare('INSERT INTO sagas(id,order_id,status,started_at,updated_at) VALUES(?,?,?,?,?)');
                    $i->execute([$sagaId,$orderId,'WAITING_INVENTORY',$now,$now]);
                    $this->step($sagaId,'inventory_reservation','REQUESTED',$eventId,$data);
                    $this->emit($sagaId,'wms.reservation.create_requested','wms.reservation.create_requested',[
                        'order_id'=>$orderId,'customer_id'=>$data['customer_id']??null,'currency'=>$data['currency']??'UZS','amount'=>$data['amount']??null,'items'=>$data['items']??[]
                    ]);
                }
            } else {
                $orderId=(string)($data['order_id']??'');
                if($orderId==='') throw new RuntimeException('order_id_required_for_result_event');
                $q=$this->db->prepare('SELECT * FROM sagas WHERE order_id=? FOR UPDATE'); $q->execute([$orderId]); $s=$q->fetch();
                if(!$s) throw new RuntimeException('saga_not_found');
                $sid=$s['id'];
                switch($type) {
                    case 'wms.reservation.created':
                        if($s['status']!=='WAITING_INVENTORY') break;
                        $reservations=$data['reservations']??[];
                        if(!is_array($reservations)||count($reservations)<1) {
                            $legacy=(string)($data['reservation_id']??'');
                            $reservations=$legacy!==''?[['reservation_id'=>$legacy]]:[];
                        }
                        if(count($reservations)<1) throw new RuntimeException('reservation_ids_missing');
                        $ids=array_values(array_map(static fn($r)=>(string)($r['reservation_id']??''),$reservations));
                        if(in_array('', $ids, true)) throw new RuntimeException('invalid_reservation_ids');
                        $rid=$ids[0];
                        $this->update($sid,'WAITING_PAYMENT',['reservation_id'=>$rid,'reservation_ids'=>json_encode($ids,JSON_THROW_ON_ERROR)]);
                        $this->step($sid,'inventory_reservation','SUCCEEDED',$eventId,$data);
                        $this->emit($sid,'payment.intent.create_requested','payment.intent.create_requested',[
                            'order_id'=>$orderId,'customer_id'=>$data['customer_id']??null,
                            'amount'=>$data['amount']??null,'currency'=>$data['currency']??'UZS',
                            'reservation_id'=>$rid
                        ]);
                        break;
                    case 'wms.reservation.rejected':
                    case 'wms.reservation.expired':
                        if(in_array($s['status'],['COMPLETED','COMPENSATING','FAILED'],true)) break;
                        $this->update($sid,'FAILED',['failure_code'=>$type]);
                        $this->step($sid,'inventory_reservation','FAILED',$eventId,$data);
                        $this->emit($sid,'order.inventory.rejected','order.inventory.rejected',['order_id'=>$orderId,'reason'=>$type]);
                        break;
                    case 'payment.intent.created':
                        if($s['status']==='WAITING_PAYMENT') $this->update($sid,'WAITING_PAYMENT',['payment_intent_id'=>$data['payment_intent_id']??null]);
                        break;
                    case 'payment.succeeded':
                        if($s['status']!=='WAITING_PAYMENT') break;
                        $this->update($sid,'COMMITTING_INVENTORY',['payment_intent_id'=>$data['payment_intent_id']??$s['payment_intent_id']]);
                        $this->step($sid,'payment','SUCCEEDED',$eventId,$data);
                        $this->emit($sid,'wms.reservation.commit_requested','wms.reservation.commit_requested',[
                            'order_id'=>$orderId,'reservation_ids'=>$this->reservationIds($s),
                            'payment_intent_id'=>$data['payment_intent_id']??null
                        ]);
                        $this->emit($sid,'order.payment.succeeded','order.payment.succeeded',[
                            'order_id'=>$orderId,'payment_intent_id'=>$data['payment_intent_id']??null
                        ]);
                        break;
                    case 'payment.failed':
                    case 'payment.cancelled':
                        // A failure/cancellation may release inventory only while payment is pending.
                        // Once success has moved the saga to COMMITTING_INVENTORY, a late failure
                        // event must not race the inventory commit and release the same reservation.
                        if($s['status']!=='WAITING_PAYMENT') break;
                        $this->update($sid,'COMPENSATING',['failure_code'=>$type]);
                        $this->step($sid,'payment','FAILED',$eventId,$data);
                        $this->emit($sid,'wms.reservation.release_requested','wms.reservation.release_requested',[
                            'order_id'=>$orderId,'reservation_ids'=>$this->reservationIds($s),'reason'=>$type
                        ]);
                        $this->emit($sid,'order.payment.failed','order.payment.failed',['order_id'=>$orderId,'reason'=>$type]);
                        break;
                    case 'wms.reservation.committed':
                        if($s['status']!=='COMMITTING_INVENTORY') break;
                        $this->update($sid,'COMPLETED',['completed_at'=>gmdate('Y-m-d H:i:s.u')]);
                        $this->step($sid,'inventory_commit','SUCCEEDED',$eventId,$data);
                        $this->emit($sid,'order.ready_for_fulfillment','order.ready_for_fulfillment',['order_id'=>$orderId]);
                        break;
                    case 'wms.reservation.commit_failed':
                        if($s['status']!=='COMMITTING_INVENTORY') break;
                        $this->update($sid,'COMPENSATING_PAYMENT',['failure_code'=>'INVENTORY_COMMIT_FAILED']);
                        $this->step($sid,'inventory_commit','FAILED',$eventId,$data);
                        $this->emit($sid,'payment.refund_requested','payment.refund_requested',[
                            'order_id'=>$orderId,'payment_intent_id'=>$s['payment_intent_id'],
                            'reason'=>'INVENTORY_COMMIT_FAILED'
                        ]);
                        $this->emit($sid,'order.payment.compensation_required','order.payment.compensation_required',[
                            'order_id'=>$orderId,'reason'=>'INVENTORY_COMMIT_FAILED'
                        ]);
                        break;
                    case 'payment.refunded':
                        if($s['status']!=='COMPENSATING_PAYMENT') break;
                        $this->update($sid,'FAILED',['completed_at'=>gmdate('Y-m-d H:i:s.u')]);
                        $this->step($sid,'payment_refund','SUCCEEDED',$eventId,$data);
                        $this->emit($sid,'order.payment.refunded','order.payment.refunded',['order_id'=>$orderId]);
                        break;
                    case 'payment.refund.failed':
                        if($s['status']!=='COMPENSATING_PAYMENT') break;
                        $this->update($sid,'MANUAL_REVIEW',['failure_code'=>'PAYMENT_REFUND_FAILED']);
                        $this->step($sid,'payment_refund','FAILED',$eventId,$data);
                        $this->emit($sid,'order.manual_review_required','order.manual_review_required',[
                            'order_id'=>$orderId,'reason'=>'PAYMENT_REFUND_FAILED'
                        ]);
                        break;
                    case 'wms.reservation.compensation_failed':
                        if(!in_array($s['status'],['WAITING_INVENTORY','COMPENSATING'],true)) break;
                        $this->update($sid,'MANUAL_REVIEW',['failure_code'=>'INVENTORY_COMPENSATION_FAILED']);
                        $this->step($sid,'inventory_compensation','FAILED',$eventId,$data);
                        $this->emit($sid,'order.manual_review_required','order.manual_review_required',[
                            'order_id'=>$orderId,'reason'=>'INVENTORY_COMPENSATION_FAILED',
                            'reservation_ids'=>$data['reservation_ids']??[]
                        ]);
                        break;
                    case 'wms.reservation.release_failed':
                        if($s['status']!=='COMPENSATING') break;
                        $this->update($sid,'MANUAL_REVIEW',['failure_code'=>'INVENTORY_RELEASE_FAILED']);
                        $this->step($sid,'inventory_compensation','FAILED',$eventId,$data);
                        $this->emit($sid,'order.manual_review_required','order.manual_review_required',[
                            'order_id'=>$orderId,'reason'=>'INVENTORY_RELEASE_FAILED'
                        ]);
                        break;
                    case 'wms.reservation.released':
                        if($s['status']!=='COMPENSATING') break;
                        $this->update($sid,'FAILED',['completed_at'=>gmdate('Y-m-d H:i:s.u')]);
                        $this->step($sid,'inventory_compensation','SUCCEEDED',$eventId,$data);
                        break;
                }
            }
            $this->db->commit();
        } catch(\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Moves stale in-flight sagas to deterministic timeout/compensation states.
     * Returns the number of sagas transitioned. Safe to run periodically.
     */
    public function recoverExpired(int $limit=100): int {
        $limit=max(1,min(500,$limit));
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT * FROM sagas
                WHERE status IN ('WAITING_INVENTORY','WAITING_PAYMENT','COMMITTING_INVENTORY','COMPENSATING','COMPENSATING_PAYMENT')
                  AND updated_at < DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 10 MINUTE)
                ORDER BY updated_at LIMIT ? FOR UPDATE SKIP LOCKED");
            $q->bindValue(1,$limit,PDO::PARAM_INT); $q->execute(); $rows=$q->fetchAll();
            foreach($rows as $s) {
                $id=(string)$s['id']; $order=(string)$s['order_id']; $status=(string)$s['status'];
                switch($status) {
                    case 'WAITING_INVENTORY':
                        $this->update($id,'FAILED',['failure_code'=>'INVENTORY_TIMEOUT','completed_at'=>gmdate('Y-m-d H:i:s.u')]);
                        $this->emit($id,'order.inventory.rejected','order.inventory.rejected',['order_id'=>$order,'reason'=>'INVENTORY_TIMEOUT']);
                        break;
                    case 'WAITING_PAYMENT':
                        $this->update($id,'COMPENSATING',['failure_code'=>'PAYMENT_TIMEOUT']);
                        $this->emit($id,'wms.reservation.release_requested','wms.reservation.release_requested',[
                            'order_id'=>$order,'reservation_ids'=>$this->reservationIds($s),'reason'=>'PAYMENT_TIMEOUT'
                        ]);
                        $this->emit($id,'order.payment.failed','order.payment.failed',['order_id'=>$order,'reason'=>'PAYMENT_TIMEOUT']);
                        break;
                    case 'COMMITTING_INVENTORY':
                        $this->update($id,'COMPENSATING_PAYMENT',['failure_code'=>'INVENTORY_COMMIT_TIMEOUT']);
                        $this->emit($id,'payment.refund_requested','payment.refund_requested',[
                            'order_id'=>$order,'payment_intent_id'=>$s['payment_intent_id'],'reason'=>'INVENTORY_COMMIT_TIMEOUT'
                        ]);
                        $this->emit($id,'order.payment.compensation_required','order.payment.compensation_required',[
                            'order_id'=>$order,'reason'=>'INVENTORY_COMMIT_TIMEOUT'
                        ]);
                        break;
                    case 'COMPENSATING':
                        $this->update($id,'MANUAL_REVIEW',['failure_code'=>'INVENTORY_RELEASE_TIMEOUT']);
                        $this->emit($id,'order.manual_review_required','order.manual_review_required',[
                            'order_id'=>$order,'reason'=>'INVENTORY_RELEASE_TIMEOUT'
                        ]);
                        break;
                    case 'COMPENSATING_PAYMENT':
                        $this->update($id,'MANUAL_REVIEW',['failure_code'=>'PAYMENT_REFUND_TIMEOUT']);
                        $this->emit($id,'order.manual_review_required','order.manual_review_required',[
                            'order_id'=>$order,'reason'=>'PAYMENT_REFUND_TIMEOUT'
                        ]);
                        break;
                }
                $this->step($id,'timeout_recovery','TRIGGERED','system:recovery',['previous_status'=>$status]);
            }
            $this->db->commit();
            return count($rows);
        } catch(\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function reservationIds(array $s): array {
        $ids=[];
        if(!empty($s['reservation_ids'])) {
            $decoded=json_decode((string)$s['reservation_ids'],true);
            if(is_array($decoded)) $ids=array_values(array_filter(array_map('strval',$decoded)));
        }
        if(!$ids&&!empty($s['reservation_id'])) $ids=[(string)$s['reservation_id']];
        return $ids;
    }

    private function update(string $id,string $status,array $fields=[]): void {
        $sets=['status=?','version=version+1','updated_at=?']; $values=[$status,gmdate('Y-m-d H:i:s.u')];
        foreach(['reservation_id','reservation_ids','payment_intent_id','failure_code','completed_at'] as $f) {
            if(array_key_exists($f,$fields)) { $sets[]="$f=?"; $values[]=$fields[$f]; }
        }
        $values[]=$id; $q=$this->db->prepare('UPDATE sagas SET '.implode(',',$sets).' WHERE id=?'); $q->execute($values);
    }
    private function step(string $id,string $name,string $status,string $correlation,array $details): void {
        $q=$this->db->prepare('INSERT INTO saga_steps(saga_id,step_name,step_status,correlation_id,details,created_at) VALUES(?,?,?,?,?,?)');
        $q->execute([$id,$name,$status,$correlation,json_encode($details,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s.u')]);
    }
    private function emit(string $sagaId,string $type,string $routing,array $data): void {
        $id=self::uuid(); $payload=['event_id'=>$id,'event_type'=>$type,'occurred_at'=>gmdate(DATE_ATOM),'data'=>$data];
        $q=$this->db->prepare('INSERT INTO saga_outbox(id,saga_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');
        $q->execute([$id,$sagaId,$type,$routing,json_encode($payload,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s.u')]);
    }
    private static function uuid(): string {
        $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
}
