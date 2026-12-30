#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php -r '
require $argv[1];
use Alibozar\Internal\InternalServiceAuth;
$dir=sys_get_temp_dir()."/alibozar-phase52-".bin2hex(random_bytes(6)); putenv("INTERNAL_AUTH_REPLAY_DIR=$dir");
$secret=str_repeat("K",48); $caller="checkout-service"; $method="POST"; $path="/v1/internal/orders/from-checkout"; $body="{\"order_id\":101}"; $ts=(string)time(); $nonce=bin2hex(random_bytes(24)); $digest=hash("sha256",$body);
$canonical=$method."\n".$path."\n".$ts."\n".$caller."\n".$nonce."\n".$digest; $sig=hash_hmac("sha256",$canonical,$secret);
$verify=function($b,$n=null,$d=null,$s=null) use ($secret,$caller,$method,$path,$ts,$nonce,$digest,$sig) { return InternalServiceAuth::verify($secret,$caller,$method,$path,$caller,$ts,$n??$nonce,$d??$digest,$s??$sig,null,$b); };
if(!$verify($body)) exit(1);
if($verify($body)) exit(2); // one-time nonce
$nonce2=bin2hex(random_bytes(24)); if($verify("{\"order_id\":102}",$nonce2)) exit(3); // body tampering
$nonce3=bin2hex(random_bytes(24)); if($verify($body,$nonce3,$digest,str_repeat("0",64))) exit(4);
$nonce4=bin2hex(random_bytes(24)); $old=(string)(time()-61); $oldCanonical=$method."\n".$path."\n".$old."\n".$caller."\n".$nonce4."\n".$digest;
if(InternalServiceAuth::verify($secret,$caller,$method,$path,$caller,$old,$nonce4,$digest,hash_hmac("sha256",$oldCanonical,$secret),null,$body)) exit(5);
if(InternalServiceAuth::verify($secret,$caller,$method,$path,"other-service",$ts,bin2hex(random_bytes(24)),$digest,$sig,null,$body)) exit(6);
echo "phase52 replay and body-integrity tests passed\n";
' "$ROOT/src/InternalServiceAuth.php"
for f in src/InternalServiceAuth.php catalog-service/src/InternalServiceAuth.php customer-service/src/InternalServiceAuth.php order-service/src/InternalServiceAuth.php checkout-service/src/HttpClient.php; do php -l "$ROOT/$f" >/dev/null; done
echo "phase52 syntax checks passed"
