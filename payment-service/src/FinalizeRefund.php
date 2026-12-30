<?php
declare(strict_types=1);
require __DIR__.'/Database.php';
use Alibozar\Payment\Database;
if(PHP_SAPI!=='cli' || $argc<4) { fwrite(STDERR,"Usage: php src/FinalizeRefund.php <refund_uuid> <completed|failed> <provider_reference|failure_code>\n"); exit(2); }
[$script,$id,$result,$reference]=$argv;
if(!in_array($result,['completed','failed'],true) || $reference==='') { fwrite(STDERR,"Invalid result/reference\n"); exit(2); }
$db=Database::connect(); $db->beginTransaction();
try {
 $q=$db->prepare('SELECT * FROM payment_refunds WHERE id=? FOR UPDATE'); $q->execute([$id]); $r=$q->fetch(); if(!$r) throw new RuntimeException('refund_not_found');
 if($r['status']==='completed' || $r['status']==='failed') { $db->commit(); fwrite(STDOUT,'already_finalized='.$r['status']."\n"); exit(0); }
 $status=$result; $now=gmdate('Y-m-d H:i:s.u');
 $u=$db->prepare('UPDATE payment_refunds SET status=?,provider_reference=?,failure_code=?,updated_at=? WHERE id=?');
 $u->execute([$status,$result==='completed'?$reference:null,$result==='failed'?$reference:null,$now,$id]);
 if($result==='completed') $db->prepare("UPDATE payment_intents SET status='REFUNDED',updated_at=? WHERE id=?")->execute([$now,$r['payment_intent_id']]);
 $eventId=uuidv4(); $type=$result==='completed'?'payment.refunded':'payment.refund.failed';
 $data=['refund_id'=>$id,'payment_intent_id'=>$r['payment_intent_id'],'order_id'=>$r['order_id'],'reason'=>$r['reason'],'provider_reference'=>$result==='completed'?$reference:null,'failure_code'=>$result==='failed'?$reference:null];
 $body=json_encode(['event_id'=>$eventId,'event_type'=>$type,'occurred_at'=>gmdate(DATE_ATOM),'data'=>$data],JSON_THROW_ON_ERROR);
 $out=$db->prepare('INSERT INTO payment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');
 $out->execute([$eventId,$r['payment_intent_id'],$type,$type,$body,$now]);
 $db->commit(); fwrite(STDOUT,'refund_finalized='.$result.' event_id='.$eventId."\n");
} catch(Throwable $e) { if($db->inTransaction()) $db->rollBack(); fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
function uuidv4(): string { $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128); $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
