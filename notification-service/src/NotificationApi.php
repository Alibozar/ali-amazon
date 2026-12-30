<?php
declare(strict_types=1);
final class NotificationApi {
 private PDO $db; private string $secret; private string $issuer; private string $aud;
 public function __construct(){
  $h=getenv('NOTIFY_DB_HOST')?:'db';$p=getenv('NOTIFY_DB_PORT')?:'3306';$n=getenv('NOTIFY_DB_NAME')?:'alibozar_notification';$u=getenv('NOTIFY_DB_USER')?:'root';$pw=getenv('NOTIFY_DB_PASSWORD')?:'';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $this->secret=getenv('JWT_SECRET')?:'';$this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->aud=getenv('JWT_AUDIENCE')?:'alibozar-api';if(strlen($this->secret)<32)throw new RuntimeException('jwt_configuration_error');
 }
 private function claims():array{
  $h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\s+(.+)$/i',$h,$m))throw new RuntimeException('unauthorized');
  $p=explode('.',$m[1]);if(count($p)!==3)throw new RuntimeException('unauthorized');
  $sig=base64_decode(strtr($p[2],'-_','+/'));if($sig===false||!hash_equals(hash_hmac('sha256',$p[0].'.'.$p[1],$this->secret,true),$sig))throw new RuntimeException('unauthorized');
  $c=json_decode(base64_decode(strtr($p[1],'-_','+/')),true);
  if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->aud||($c['exp']??0)<=time()||!ctype_digit((string)($c['sub']??'')))throw new RuntimeException('unauthorized');return $c;
 }
 private function body():array{$x=json_decode(file_get_contents('php://input'),true);return is_array($x)?$x:[];}
 private function send(int $s,array $v):never{http_response_code($s);header('Content-Type: application/json; charset=utf-8');echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
 public function run():void{
  $c=$this->claims();$uid=(int)$c['sub'];$role=(string)($c['role']??'buyer');$m=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';$b=$this->body();
  if($path==='/health')$this->send(200,['status'=>'ok','service'=>'notification-service']);
  if($path==='/v1/notifications/preferences'&&$m==='GET'){
   $q=$this->db->prepare('INSERT IGNORE INTO notification_preferences(user_id) VALUES(?)');$q->execute([$uid]);$q=$this->db->prepare('SELECT * FROM notification_preferences WHERE user_id=?');$q->execute([$uid]);$this->send(200,['preferences'=>$q->fetch()]);
  }
  if($path==='/v1/notifications/preferences'&&$m==='PATCH'){
   $allowed=['email_enabled','sms_enabled','telegram_enabled','in_app_enabled','marketing_enabled'];$sets=[];$vals=[];
   foreach($allowed as $k)if(array_key_exists($k,$b)){$sets[]="$k=?";$vals[]=!empty($b[$k])?1:0;}
   if(!$sets)$this->send(422,['error'=>'no_preferences']);$this->db->prepare('INSERT IGNORE INTO notification_preferences(user_id) VALUES(?)')->execute([$uid]);$vals[]=$uid;$this->db->prepare('UPDATE notification_preferences SET '.implode(',',$sets).' WHERE user_id=?')->execute($vals);$this->send(200,['message'=>'preferences_updated']);
  }
  if($path==='/v1/notifications'&&$m==='POST'){
   $channel=(string)($b['channel']??'');$to=trim((string)($b['recipient']??''));$template=trim((string)($b['template_key']??''));$body=trim((string)($b['body']??''));$key=trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY']??$b['idempotency_key']??''));
   if(!in_array($channel,['email','sms','telegram','in_app'],true)||$to===''||strlen($to)>190||$template===''||strlen($template)>100||$body===''||strlen($body)>10000)$this->send(422,['error'=>'invalid_notification']);
   if($key!==''&&strlen($key)>120)$this->send(422,['error'=>'invalid_idempotency_key']);
   $pref=$this->db->prepare('SELECT * FROM notification_preferences WHERE user_id=?');$pref->execute([$uid]);$settings=$pref->fetch();
   $col=$channel.'_enabled';if($settings&&empty($settings[$col]))$this->send(403,['error'=>'channel_disabled']);
   if(!empty($b['marketing'])&&(!$settings||empty($settings['marketing_enabled'])))$this->send(403,['error'=>'marketing_consent_required']);
   try{$q=$this->db->prepare('INSERT INTO notification_messages(user_id,channel,recipient,template_key,subject,body,payload,idempotency_key) VALUES(?,?,?,?,?,?,?,?)');$q->execute([$uid,$channel,$to,$template,substr((string)($b['subject']??''),0,190),$body,isset($b['payload'])?json_encode($b['payload'],JSON_THROW_ON_ERROR):null,$key?:null]);$id=(int)$this->db->lastInsertId();}
   catch(PDOException $e){if($key!==''&&(string)$e->getCode()==='23000'){$q=$this->db->prepare('SELECT id,status FROM notification_messages WHERE user_id=? AND idempotency_key=?');$q->execute([$uid,$key]);$old=$q->fetch();$this->send(200,['notification'=>$old,'idempotent_replay'=>true]);}throw $e;}
   $this->send(202,['notification_id'=>$id,'status'=>'queued']);
  }
  if($path==='/v1/notifications'&&$m==='GET'){$q=$this->db->prepare('SELECT id,channel,template_key,subject,status,attempts,created_at,processed_at FROM notification_messages WHERE user_id=? ORDER BY id DESC LIMIT 100');$q->execute([$uid]);$this->send(200,['notifications'=>$q->fetchAll()]);}
  if($path==='/v1/admin/notifications'&&$m==='GET'){
   if($role!=='admin')$this->send(403,['error'=>'forbidden']);$status=(string)($_GET['status']??'queued');if(!in_array($status,['queued','processing','simulated','failed'],true))$this->send(422,['error'=>'invalid_status']);$q=$this->db->prepare('SELECT id,user_id,channel,recipient,template_key,subject,status,attempts,last_error,created_at,processed_at FROM notification_messages WHERE status=? ORDER BY id LIMIT 200');$q->execute([$status]);$this->send(200,['notifications'=>$q->fetchAll()]);
  }
  $this->send(404,['error'=>'not_found']);
 }
}
