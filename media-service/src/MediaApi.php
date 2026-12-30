<?php
declare(strict_types=1);
final class MediaApi {
 private PDO $db; private string $secret; private string $issuer; private string $aud; private string $dir; private int $max;
 public function __construct(){
  $h=getenv('MEDIA_DB_HOST')?:'db';$p=getenv('MEDIA_DB_PORT')?:'3306';$n=getenv('MEDIA_DB_NAME')?:'alibozar_media';$u=getenv('MEDIA_DB_USER')?:'root';$pw=getenv('MEDIA_DB_PASSWORD')?:'';
  $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
  $this->secret=getenv('JWT_SECRET')?:'';$this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity';$this->aud=getenv('JWT_AUDIENCE')?:'alibozar-api';
  if(strlen($this->secret)<32)throw new RuntimeException('jwt_configuration_error');
  $this->dir=getenv('MEDIA_STORAGE_PATH')?:'/var/lib/alibozar-media';$this->max=max(1024,min(52428800,(int)(getenv('MEDIA_MAX_BYTES')?:10485760)));
  if(!is_dir($this->dir)&&!mkdir($this->dir,0700,true)&&!is_dir($this->dir))throw new RuntimeException('storage_unavailable');
 }
 private function claims():array{
  $h=$_SERVER['HTTP_AUTHORIZATION']??'';if(!preg_match('/^Bearer\s+(.+)$/i',$h,$m))throw new RuntimeException('unauthorized');
  $p=explode('.',$m[1]);if(count($p)!==3)throw new RuntimeException('unauthorized');
  $sig=base64_decode(strtr($p[2],'-_','+/'));if($sig===false||!hash_equals(hash_hmac('sha256',$p[0].'.'.$p[1],$this->secret,true),$sig))throw new RuntimeException('unauthorized');
  $c=json_decode(base64_decode(strtr($p[1],'-_','+/')),true);
  if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->aud||($c['exp']??0)<=time()||(int)($c['nbf']??0)>time()||!ctype_digit((string)($c['sub']??'')))throw new RuntimeException('unauthorized');return $c;
 }
 private function send(int $s,array $v):never{http_response_code($s);header('Content-Type: application/json; charset=utf-8');echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
 private function admin(array $c):bool{return ($c['role']??'')==='admin';}
 private function owned(array $c,array $row):bool{return $this->admin($c)||(int)$row['owner_user_id']===(int)$c['sub'];}
 private function safeName(string $name):string{$name=basename(str_replace('\\','/',$name));$name=preg_replace('/[^A-Za-z0-9._-]/','_',$name)??'file';return substr($name,0,180)?:'file';}
 public function run():void{
  if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/health')$this->send(200,['status'=>'ok','service'=>'media-service']);
  $c=$this->claims();$uid=(int)$c['sub'];$role=(string)($c['role']??'buyer');$method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
  if($path==='/v1/media/upload'&&$method==='POST'){
   if(!in_array($role,['seller','admin'],true))$this->send(403,['error'=>'seller_or_admin_required']);
   if(!isset($_FILES['file'])||!is_array($_FILES['file'])||($_FILES['file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)$this->send(422,['error'=>'file_required_or_upload_failed']);
   $f=$_FILES['file'];$size=(int)($f['size']??0);if($size<1||$size>$this->max)$this->send(413,['error'=>'file_size_out_of_range','max_bytes'=>$this->max]);
   $tmp=(string)$f['tmp_name'];if(!is_uploaded_file($tmp))$this->send(422,['error'=>'invalid_upload']);
   $fi=new finfo(FILEINFO_MIME_TYPE);$mime=$fi->file($tmp)?:'application/octet-stream';
   $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'];
   if(!isset($types[$mime]))$this->send(415,['error'=>'unsupported_file_type','allowed'=>array_keys($types)]);
   $purpose=(string)($_POST['purpose']??'general');if(!in_array($purpose,['product_image','seller_document','support_attachment','general'],true))$this->send(422,['error'=>'invalid_purpose']);
   if($purpose==='product_image'&&!str_starts_with($mime,'image/'))$this->send(422,['error'=>'product_image_must_be_image']);
   $key=bin2hex(random_bytes(32));$dest=$this->dir.'/'.$key.'.'.$types[$mime];
   if(!move_uploaded_file($tmp,$dest))$this->send(503,['error'=>'storage_write_failed']);@chmod($dest,0600);
   $sha=hash_file('sha256',$dest);$name=$this->safeName((string)($f['name']??'upload'));
   try{$q=$this->db->prepare("INSERT INTO media_objects(owner_user_id,purpose,original_name,storage_key,mime_type,extension,size_bytes,sha256,visibility) VALUES(?,?,?,?,?,?,?,?,?)");$q->execute([$uid,$purpose,$name,$key,$mime,$types[$mime],$size,$sha,($purpose==='product_image'?'private':'private')]);$id=(int)$this->db->lastInsertId();}
   catch(Throwable $e){@unlink($dest);throw $e;}
   $this->send(201,['media'=>['id'=>$id,'purpose'=>$purpose,'original_name'=>$name,'mime_type'=>$mime,'size_bytes'=>$size,'sha256'=>$sha,'status'=>'active'],'content_endpoint'=>"/api/v1/media/$id/content"]);
  }
  if($path==='/v1/media'&&$method==='GET'){
   $q=$this->db->prepare('SELECT id,owner_user_id,purpose,original_name,mime_type,size_bytes,visibility,status,created_at FROM media_objects WHERE '.($this->admin($c)?'1=1':'owner_user_id=?').' AND status="active" ORDER BY id DESC LIMIT 100');
   $q->execute($this->admin($c)?[]:[$uid]);$this->send(200,['media'=>$q->fetchAll()]);
  }
  if(preg_match('#^/v1/media/(\\d+)(/content)?$#',$path,$m)){
   $q=$this->db->prepare('SELECT * FROM media_objects WHERE id=? AND status="active"');$q->execute([(int)$m[1]]);$row=$q->fetch();
   if(!$row||!$this->owned($c,$row))$this->send(404,['error'=>'media_not_found']);
   if(($m[2]??'')==='/content'&&$method==='GET'){
    $file=$this->dir.'/'.$row['storage_key'].'.'.$row['extension'];if(!is_file($file))$this->send(404,['error'=>'media_content_missing']);
    header('Content-Type: '.$row['mime_type']);header('Content-Length: '.(string)filesize($file));header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="'.$this->safeName($row['original_name']).'"');readfile($file);exit;
   }
   if(($m[2]??'')===''&&$method==='GET')$this->send(200,['media'=>['id'=>(int)$row['id'],'owner_user_id'=>(int)$row['owner_user_id'],'purpose'=>$row['purpose'],'original_name'=>$row['original_name'],'mime_type'=>$row['mime_type'],'size_bytes'=>(int)$row['size_bytes'],'sha256'=>$row['sha256'],'status'=>$row['status'],'created_at'=>$row['created_at']]]);
   if(($m[2]??'')===''&&$method==='DELETE'){
    $this->db->prepare('UPDATE media_objects SET status="deleted",deleted_at=UTC_TIMESTAMP() WHERE id=?')->execute([(int)$row['id']]);
    $file=$this->dir.'/'.$row['storage_key'].'.'.$row['extension'];if(is_file($file))@unlink($file);$this->send(200,['deleted'=>true]);
   }
  }
  $this->send(404,['error'=>'not_found']);
 }
}
