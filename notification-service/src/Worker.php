<?php
declare(strict_types=1);
$h=getenv('NOTIFY_DB_HOST')?:'db';$p=getenv('NOTIFY_DB_PORT')?:'3306';$n=getenv('NOTIFY_DB_NAME')?:'alibozar_notification';$u=getenv('NOTIFY_DB_USER')?:'root';$pw=getenv('NOTIFY_DB_PASSWORD')?:'';
$db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$limit=max(1,min(100,(int)($argv[1]??20)));$done=0;
for($i=0;$i<$limit;$i++){
 $db->beginTransaction();
 try{
  $q=$db->query("SELECT * FROM notification_messages WHERE status='queued' AND available_at<=UTC_TIMESTAMP() ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED");$row=$q->fetch();
  if(!$row){$db->commit();break;}
  $db->prepare("UPDATE notification_messages SET status='processing',attempts=attempts+1 WHERE id=?")->execute([$row['id']]);$db->commit();
  // Safe development adapter: never sends real email/SMS/Telegram.
  fwrite(STDOUT,json_encode(['adapter'=>'log_only','notification_id'=>$row['id'],'channel'=>$row['channel'],'recipient_redacted'=>substr($row['recipient'],0,2).'***','template_key'=>$row['template_key']]).PHP_EOL);
  $db->prepare("UPDATE notification_messages SET status='simulated',processed_at=UTC_TIMESTAMP(),last_error=NULL WHERE id=? AND status='processing'")->execute([$row['id']]);$done++;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
}
echo "processed=$done\n";
