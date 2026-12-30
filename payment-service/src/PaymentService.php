<?php
declare(strict_types=1);
namespace Alibozar\Payment;
use PDO;
use RuntimeException;
final class PaymentService {
    public function __construct(private PDO $db) {}

    public function createIntent(array $input, string $key): array {
        if ($key==='' || strlen($key)>128) throw new RuntimeException('invalid_idempotency_key');
        $orderId=trim((string)($input['order_id']??''));
        $customerId=trim((string)($input['customer_id']??''));
        $currency=strtoupper((string)($input['currency']??'UZS'));
        $amount=$input['amount']??null;
        $provider=(string)($input['provider']??'manual');
        if($orderId==='' || $customerId==='') throw new RuntimeException('order_id_and_customer_id_required');
        if(!preg_match('/^[A-Z]{3}$/',$currency)) throw new RuntimeException('invalid_currency');
        if(!is_numeric($amount) || (float)$amount<=0) throw new RuntimeException('invalid_amount');
        if(!preg_match('/^[a-zA-Z0-9_-]{2,40}$/',$provider)) throw new RuntimeException('invalid_provider');

        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM payment_intents WHERE idempotency_key=?');
            $q->execute([$key]); $existing=$q->fetch();
            if($existing) { $this->db->commit(); return $this->get($existing['id']); }

            $id=self::uuid(); $now=gmdate('Y-m-d H:i:s.u');
            $stmt=$this->db->prepare('INSERT INTO payment_intents
                (id,order_id,customer_id,amount,currency,status,provider,idempotency_key,created_at,updated_at)
                VALUES(?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$id,$orderId,$customerId,number_format((float)$amount,2,'.',''),$currency,
                'CREATED',$provider,$key,$now,$now]);
            $this->transaction($id,'AUTHORIZE',(float)$amount,$currency,'PENDING',null,null);

            $eventId=self::uuid();
            $payload=['event_id'=>$eventId,'event_type'=>'payment.intent.created','occurred_at'=>gmdate(DATE_ATOM),
                'data'=>['payment_intent_id'=>$id,'order_id'=>$orderId,'customer_id'=>$customerId,
                'amount'=>number_format((float)$amount,2,'.',''),'currency'=>$currency,'provider'=>$provider]];
            $out=$this->db->prepare('INSERT INTO payment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');
            $out->execute([$eventId,$id,'payment.intent.created','payment.intent.created',json_encode($payload,JSON_THROW_ON_ERROR),$now]);
            $this->db->commit();
            return $this->get($id);
        } catch(\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            if($e instanceof \PDOException && (string)$e->getCode()==='23000') {
                $q=$this->db->prepare('SELECT id FROM payment_intents WHERE idempotency_key=?'); $q->execute([$key]);
                $found=$q->fetchColumn(); if($found) return $this->get((string)$found);
            }
            throw $e;
        }
    }

    public function get(string $id): array {
        $q=$this->db->prepare('SELECT * FROM payment_intents WHERE id=?'); $q->execute([$id]); $row=$q->fetch();
        if(!$row) throw new RuntimeException('payment_not_found');
        $t=$this->db->prepare('SELECT * FROM payment_transactions WHERE payment_intent_id=? ORDER BY created_at'); $t->execute([$id]);
        $row['transactions']=$t->fetchAll(); return $row;
    }

    public function recordProviderResult(string $id, string $result, ?string $providerRef=null, ?string $failureCode=null): array {
        $map=['succeeded'=>'SUCCEEDED','failed'=>'FAILED','cancelled'=>'CANCELLED'];
        if(!isset($map[$result])) throw new RuntimeException('invalid_provider_result');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM payment_intents WHERE id=? FOR UPDATE'); $q->execute([$id]); $p=$q->fetch();
            if(!$p) throw new RuntimeException('payment_not_found');
            if(in_array($p['status'],['SUCCEEDED','FAILED','CANCELLED','REFUNDED'],true)) {
                $this->db->commit(); return $this->get($id);
            }
            $status=$map[$result]; $now=gmdate('Y-m-d H:i:s.u');
            $u=$this->db->prepare('UPDATE payment_intents SET status=?,provider_reference=?,failure_code=?,updated_at=? WHERE id=?');
            $u->execute([$status,$providerRef,$failureCode,$now,$id]);
            $this->transaction($id,'CAPTURE',(float)$p['amount'],$p['currency'],$status,$providerRef,
                $failureCode?['failure_code'=>$failureCode]:null);
            $eventId=self::uuid(); $type=$status==='SUCCEEDED'?'payment.succeeded':($status==='FAILED'?'payment.failed':'payment.cancelled');
            $payload=['event_id'=>$eventId,'event_type'=>$type,'occurred_at'=>gmdate(DATE_ATOM),
                'data'=>['payment_intent_id'=>$id,'order_id'=>$p['order_id'],'amount'=>$p['amount'],
                'currency'=>$p['currency'],'provider_reference'=>$providerRef,'failure_code'=>$failureCode]];
            $out=$this->db->prepare('INSERT INTO payment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');
            $out->execute([$eventId,$id,$type,$type,json_encode($payload,JSON_THROW_ON_ERROR),$now]);
            $this->db->commit(); return $this->get($id);
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    private function transaction(string $intentId,string $type,float $amount,string $currency,string $status,?string $providerTx,?array $response): void {
        $q=$this->db->prepare('INSERT INTO payment_transactions(id,payment_intent_id,transaction_type,amount,currency,status,provider_transaction_id,provider_response,created_at) VALUES(?,?,?,?,?,?,?,?,?)');
        $q->execute([self::uuid(),$intentId,$type,number_format($amount,2,'.',''),$currency,$status,$providerTx,
            $response?json_encode($response,JSON_THROW_ON_ERROR):null,gmdate('Y-m-d H:i:s.u')]);
    }
    private static function uuid(): string {
        $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
}
