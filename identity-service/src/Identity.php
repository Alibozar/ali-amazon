<?php
declare(strict_types=1);

final class Identity {
    private PDO $db;
    private string $secret;
    private string $issuer;
    private string $audience;
    private int $accessTtl;
    private int $refreshTtl;

    public function __construct() {
        $host=getenv('IDENTITY_DB_HOST') ?: 'db';
        $port=getenv('IDENTITY_DB_PORT') ?: '3306';
        $name=getenv('IDENTITY_DB_NAME') ?: 'alibozar_identity';
        $user=getenv('IDENTITY_DB_USER') ?: 'root';
        $pass=getenv('IDENTITY_DB_PASSWORD') ?: '';
        $this->db=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$user,$pass,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false
        ]);
        $this->secret=getenv('JWT_SECRET') ?: '';
        if (strlen($this->secret)<32) throw new RuntimeException('JWT_SECRET must be at least 32 characters');
        $this->issuer=getenv('JWT_ISSUER') ?: 'alibozar-identity';
        $this->audience=getenv('JWT_AUDIENCE') ?: 'alibozar-api';
        $this->accessTtl=max(300,(int)(getenv('ACCESS_TOKEN_TTL') ?: 900));
        $this->refreshTtl=max(3600,(int)(getenv('REFRESH_TOKEN_TTL') ?: 2592000));
    }
    public function register(array $b): array {
        $email=strtolower(trim((string)($b['email'] ?? '')));
        $password=(string)($b['password'] ?? '');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>190) throw new DomainException('invalid_email');
        if (strlen($password)<12 || strlen($password)>200) throw new DomainException('password_must_be_12_to_200_characters');
        $hash=password_hash($password,PASSWORD_ARGON2ID);
        if ($hash===false) throw new RuntimeException('password_hash_failed');
        try {
            $q=$this->db->prepare("INSERT INTO users(email,password_hash,role,status) VALUES(?,?,'buyer','active')");
            $q->execute([$email,$hash]);
        } catch (PDOException $e) {
            if ((string)$e->getCode()==='23000') throw new DomainException('email_already_registered');
            throw $e;
        }
        return ['user'=>['id'=>(int)$this->db->lastInsertId(),'email'=>$email,'role'=>'buyer'],'message'=>'registration_successful'];
    }
    public function login(array $b): array {
        $email=strtolower(trim((string)($b['email'] ?? '')));
        $password=(string)($b['password'] ?? '');
        $q=$this->db->prepare("SELECT id,email,password_hash,role,status FROM users WHERE email=? LIMIT 1");
        $q->execute([$email]); $u=$q->fetch();
        if (!$u || $u['status']!=='active' || !password_verify($password,$u['password_hash'])) throw new RuntimeException('invalid_credentials');
        $this->db->prepare("UPDATE users SET last_login_at=UTC_TIMESTAMP() WHERE id=?")->execute([$u['id']]);
        return $this->issue((int)$u['id'],$u['email'],$u['role']);
    }
    public function refresh(array $b): array {
        $token=(string)($b['refresh_token'] ?? '');
        if ($token==='') throw new RuntimeException('invalid_refresh_token');
        $hash=hash('sha256',$token);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT rt.id,rt.user_id,u.email,u.role,u.status FROM refresh_tokens rt JOIN users u ON u.id=rt.user_id WHERE rt.token_hash=? AND rt.revoked_at IS NULL AND rt.expires_at>UTC_TIMESTAMP() FOR UPDATE");
            $q->execute([$hash]); $row=$q->fetch();
            if (!$row || $row['status']!=='active') throw new RuntimeException('invalid_refresh_token');
            $this->db->prepare("UPDATE refresh_tokens SET revoked_at=UTC_TIMESTAMP() WHERE id=?")->execute([$row['id']]);
            $this->db->commit();
            return $this->issue((int)$row['user_id'],$row['email'],$row['role']);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
    public function logout(array $b): void {
        $token=(string)($b['refresh_token'] ?? '');
        if ($token==='') return;
        $q=$this->db->prepare("UPDATE refresh_tokens SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=? AND revoked_at IS NULL");
        $q->execute([hash('sha256',$token)]);
    }
    public function me(string $token): array {
        $c=$this->verify($token);
        $q=$this->db->prepare("SELECT id,email,role,status,created_at FROM users WHERE id=?");
        $q->execute([(int)$c['sub']]); $u=$q->fetch();
        if (!$u || $u['status']!=='active') throw new RuntimeException('unauthorized');
        return ['id'=>(int)$u['id'],'email'=>$u['email'],'role'=>$u['role'],'created_at'=>$u['created_at']];
    }
    private function issue(int $id,string $email,string $role): array {
        $now=time();
        $permissions=match($role) {
            'admin'=>['*'],
            'seller'=>['/api/v1/media:read','/api/v1/media:write','/api/v1/notifications:read','/api/v1/notifications:write','/api/v1/customers:read','/api/v1/customers:write','/api/v1/support:read','/api/v1/support:write','/api/v1/finance:read','/api/v1/finance:write','/api/v1/sellers:read','/api/v1/sellers:write','/api/v1/products:read','/api/v1/products:write','/api/v1/prices:read','/api/v1/prices:write','/api/v1/orders:read','/api/v1/fulfillments:read','/api/v1/reviews:read','/api/v1/reviews:write','/api/v1/product-reviews:read','/api/v1/seller-ratings:read','/api/v1/promotions:read','/api/v1/promotions:write','/api/v1/returns:read','/api/v1/returns:write','/api/v1/shipping:read','/api/v1/shipping:write'],
            default=>['/api/v1/notifications:read','/api/v1/notifications:write','/api/v1/customers:read','/api/v1/customers:write','/api/v1/support:read','/api/v1/support:write','/api/v1/sellers:read','/api/v1/sellers:write','/api/v1/products:read','/api/v1/search:read','/api/v1/prices:read','/api/v1/quotes:read','/api/v1/cart:read','/api/v1/cart:write','/api/v1/checkouts:read','/api/v1/checkouts:write','/api/v1/orders:read','/api/v1/payments:read','/api/v1/reviews:read','/api/v1/reviews:write','/api/v1/product-reviews:read','/api/v1/seller-ratings:read','/api/v1/promotions:read','/api/v1/promotions:write','/api/v1/shipping:read','/api/v1/shipping:write']
        };
        $access=$this->sign(['sub'=>(string)$id,'email'=>$email,'role'=>$role,'permissions'=>$permissions,'iss'=>$this->issuer,'aud'=>$this->audience,'iat'=>$now,'nbf'=>$now,'exp'=>$now+$this->accessTtl]);
        $refresh= rtrim(strtr(base64_encode(random_bytes(48)),'+/','-_'),'=');
        $this->db->prepare("INSERT INTO refresh_tokens(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))")->execute([$id,hash('sha256',$refresh),$this->refreshTtl]);
        return ['token_type'=>'Bearer','access_token'=>$access,'expires_in'=>$this->accessTtl,'refresh_token'=>$refresh,'refresh_expires_in'=>$this->refreshTtl,'user'=>['id'=>$id,'email'=>$email,'role'=>$role]];
    }
    private function sign(array $claims): string {
        $enc=static fn($v)=>rtrim(strtr(base64_encode(json_encode($v,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'+/','-_'),'=');
        $a=$enc(['alg'=>'HS256','typ'=>'JWT']); $b=$enc($claims);
        $sig=hash_hmac('sha256',$a.'.'.$b,$this->secret,true);
        return $a.'.'.$b.'.'.rtrim(strtr(base64_encode($sig),'+/','-_'),'=');
    }
    private function verify(string $jwt): array {
        $p=explode('.',$jwt); if(count($p)!==3) throw new RuntimeException('unauthorized');
        $head=json_decode(base64_decode(strtr($p[0],'-_','+/')),true);
        if(!is_array($head)||($head['alg']??'')!=='HS256'||($head['typ']??'')!=='JWT') throw new RuntimeException('unauthorized');
        $expected=rtrim(strtr(base64_encode(hash_hmac('sha256',$p[0].'.'.$p[1],$this->secret,true)),'+/','-_'),'=');
        if(!hash_equals($expected,$p[2])) throw new RuntimeException('unauthorized');
        $c=json_decode(base64_decode(strtr($p[1],'-_','+/')),true);
        if(!is_array($c)||($c['iss']??'')!==$this->issuer||($c['aud']??'')!==$this->audience||(int)($c['exp']??0)<=time()||(int)($c['nbf']??0)>time()) throw new RuntimeException('unauthorized');
        return $c;
    }
}
