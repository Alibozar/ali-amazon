<?php
declare(strict_types=1);

final class CustomerApi {
    private PDO $db; private string $secret; private string $issuer; private string $aud;
    public function __construct() {
        $h=getenv('CUSTOMER_DB_HOST')?:'db'; $p=getenv('CUSTOMER_DB_PORT')?:'3306';
        $n=getenv('CUSTOMER_DB_NAME')?:'alibozar_customer'; $u=getenv('CUSTOMER_DB_USER')?:'root'; $pw=getenv('CUSTOMER_DB_PASSWORD')?:'';
        $this->db=new PDO("mysql:host=$h;port=$p;dbname=$n;charset=utf8mb4",$u,$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $this->secret=getenv('JWT_SECRET')?:''; $this->issuer=getenv('JWT_ISSUER')?:'alibozar-identity'; $this->aud=getenv('JWT_AUDIENCE')?:'alibozar-api';
        if(strlen($this->secret)<32) throw new RuntimeException('invalid_jwt_configuration');
    }
    private function claims(): array {
        $h=$_SERVER['HTTP_AUTHORIZATION']??''; if(!preg_match('/^Bearer\s+(.+)$/i',$h,$m)) throw new RuntimeException('unauthorized');
        $parts=explode('.',$m[1]); if(count($parts)!==3) throw new RuntimeException('unauthorized');
        $sig=base64_decode(strtr($parts[2],'-_','+/')); $want=hash_hmac('sha256',$parts[0].'.'.$parts[1],$this->secret,true);
        if($sig===false||!hash_equals($want,$sig)) throw new RuntimeException('unauthorized');
        $c=json_decode(base64_decode(strtr($parts[1],'-_','+/')),true);
        if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['exp']??0)<=time()||($c['aud']??'')!==$this->aud||!ctype_digit((string)($c['sub']??''))) throw new RuntimeException('unauthorized');
        return $c;
    }
    private function body(): array { $v=json_decode(file_get_contents('php://input'),true); return is_array($v)?$v:[]; }
    private function send(int $status,array $data): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
    private function ensure(int $uid): void { $q=$this->db->prepare('INSERT IGNORE INTO customer_profiles(user_id) VALUES(?)'); $q->execute([$uid]); }
    private function admin(array $c): bool { return ($c['role']??'')==='admin'; }
    public function run(): void {
        $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
        if($method==='GET' && preg_match('#^/internal/customers/(\d+)/addresses/(\d+)$#',$path,$m)) {
            $token=getenv('CUSTOMER_INTERNAL_SERVICE_TOKEN')?:'';
            if(!\Alibozar\Internal\InternalServiceAuth::verify($token,'checkout-service',$method,(string)$path,(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??''),(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??''))) $this->send(401,['error'=>'internal_unauthorized']);
            $q=$this->db->prepare('SELECT id,user_id,recipient_name,phone,region,city,street_address,postal_code,delivery_note,is_default FROM customer_addresses WHERE user_id=? AND id=?');
            $q->execute([(int)$m[1],(int)$m[2]]); $address=$q->fetch();
            if(!$address) $this->send(404,['error'=>'customer_address_not_found']);
            $this->send(200,['address'=>$address]);
        }
        $c=$this->claims(); $uid=(int)$c['sub']; $method=$_SERVER['REQUEST_METHOD']??'GET'; $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/'; $b=$this->body();
        $this->ensure($uid);
        if($path==='/v1/customers/me' && $method==='GET') {
            $q=$this->db->prepare('SELECT user_id,full_name,phone,birth_date,preferred_language,marketing_consent,created_at,updated_at FROM customer_profiles WHERE user_id=?'); $q->execute([$uid]); $this->send(200,['profile'=>$q->fetch()]);
        }
        if($path==='/v1/customers/me' && $method==='PATCH') {
            $name=trim((string)($b['full_name']??'')); $phone=trim((string)($b['phone']??'')); $lang=(string)($b['preferred_language']??'uz'); $birth=$b['birth_date']??null; $consent=(bool)($b['marketing_consent']??false);
            if(strlen($name)>160||strlen($phone)>32||!in_array($lang,['uz','ru','en'],true)||($birth!==null&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)$birth))) $this->send(422,['error'=>'invalid_profile']);
            $q=$this->db->prepare('UPDATE customer_profiles SET full_name=?,phone=?,birth_date=?,preferred_language=?,marketing_consent=? WHERE user_id=?'); $q->execute([$name?:null,$phone?:null,$birth,$lang,$consent,$uid]); $this->send(200,['message'=>'profile_updated']);
        }
        if($path==='/v1/customers/me/addresses' && $method==='GET') { $q=$this->db->prepare('SELECT * FROM customer_addresses WHERE user_id=? ORDER BY is_default DESC,id DESC'); $q->execute([$uid]); $this->send(200,['addresses'=>$q->fetchAll()]); }
        if($path==='/v1/customers/me/addresses' && $method==='POST') {
            foreach(['recipient_name','phone','region','city','street_address'] as $k) if(trim((string)($b[$k]??''))==='') $this->send(422,['error'=>'missing_'.$k]);
            $this->db->beginTransaction(); try { if(!empty($b['is_default'])) $this->db->prepare('UPDATE customer_addresses SET is_default=0 WHERE user_id=?')->execute([$uid]);
                $q=$this->db->prepare('INSERT INTO customer_addresses(user_id,label,recipient_name,phone,region,city,street_address,postal_code,delivery_note,is_default) VALUES(?,?,?,?,?,?,?,?,?,?)');
                $q->execute([$uid,substr((string)($b['label']??'Uy'),0,60),$b['recipient_name'],$b['phone'],$b['region'],$b['city'],$b['street_address'],$b['postal_code']??null,$b['delivery_note']??null,!empty($b['is_default'])?1:0]); $id=(int)$this->db->lastInsertId(); $this->db->commit(); $this->send(201,['id'=>$id,'message'=>'address_created']);
            } catch(Throwable $e) { if($this->db->inTransaction())$this->db->rollBack(); throw $e; }
        }
        if(preg_match('#^/v1/customers/me/addresses/(\d+)$#',$path,$m) && $method==='DELETE') { $q=$this->db->prepare('DELETE FROM customer_addresses WHERE id=? AND user_id=?'); $q->execute([(int)$m[1],$uid]); $this->send($q->rowCount()?200:404,['deleted'=>$q->rowCount()===1]); }
        if($path==='/v1/customers/me/wishlist' && $method==='GET') { $q=$this->db->prepare('SELECT id,product_id,variant_id,note,created_at FROM wishlist_items WHERE user_id=? ORDER BY id DESC'); $q->execute([$uid]); $this->send(200,['items'=>$q->fetchAll()]); }
        if($path==='/v1/customers/me/wishlist' && $method==='POST') { $pid=trim((string)($b['product_id']??'')); if($pid===''||strlen($pid)>100)$this->send(422,['error'=>'invalid_product_id']); $q=$this->db->prepare('INSERT INTO wishlist_items(user_id,product_id,variant_id,note) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE note=VALUES(note)'); $q->execute([$uid,$pid,$b['variant_id']??null,$b['note']??null]); $this->send(201,['message'=>'wishlist_item_saved']); }
        if(preg_match('#^/v1/customers/me/wishlist/(\d+)$#',$path,$m)&&$method==='DELETE') { $q=$this->db->prepare('DELETE FROM wishlist_items WHERE id=? AND user_id=?'); $q->execute([(int)$m[1],$uid]); $this->send($q->rowCount()?200:404,['deleted'=>$q->rowCount()===1]); }
        if($path==='/v1/support/tickets' && $method==='POST') { $s=trim((string)($b['subject']??'')); $msg=trim((string)($b['message']??'')); if($s===''||strlen($s)>180||$msg===''||strlen($msg)>10000)$this->send(422,['error'=>'invalid_ticket']); $cat=(string)($b['category']??'general'); if(!in_array($cat,['general','order','payment','delivery','product','account'],true))$cat='general'; $q=$this->db->prepare('INSERT INTO support_tickets(user_id,subject,category,message) VALUES(?,?,?,?)'); $q->execute([$uid,$s,$cat,$msg]); $this->send(201,['ticket_id'=>(int)$this->db->lastInsertId(),'status'=>'open']); }
        if($path==='/v1/support/tickets' && $method==='GET') { $q=$this->db->prepare('SELECT id,subject,category,status,priority,created_at,updated_at FROM support_tickets WHERE user_id=? ORDER BY id DESC'); $q->execute([$uid]); $this->send(200,['tickets'=>$q->fetchAll()]); }
        if($path==='/v1/admin/customers/support' && $method==='GET') { if(!$this->admin($c))$this->send(403,['error'=>'forbidden']); $status=(string)($_GET['status']??'open'); $allowed=['open','in_progress','resolved','closed']; if(!in_array($status,$allowed,true))$status='open'; $q=$this->db->prepare('SELECT id,user_id,subject,category,message,status,priority,created_at,updated_at FROM support_tickets WHERE status=? ORDER BY created_at ASC LIMIT 200'); $q->execute([$status]); $this->send(200,['tickets'=>$q->fetchAll()]); }
        if(preg_match('#^/v1/admin/customers/support/(\d+)$#',$path,$m)&&$method==='PATCH') { if(!$this->admin($c))$this->send(403,['error'=>'forbidden']); $status=(string)($b['status']??''); $priority=(string)($b['priority']??'normal'); if(!in_array($status,['open','in_progress','resolved','closed'],true)||!in_array($priority,['low','normal','high'],true))$this->send(422,['error'=>'invalid_status_or_priority']); $q=$this->db->prepare('UPDATE support_tickets SET status=?,priority=?,admin_note=? WHERE id=?'); $q->execute([$status,$priority,$b['admin_note']??null,(int)$m[1]]); $this->send($q->rowCount()?200:404,['message'=>'ticket_updated']); }
        if($path==='/health') $this->send(200,['status'=>'ok','service'=>'customer-service']);
        $this->send(404,['error'=>'not_found']);
    }
}
