#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php -r '
require $argv[1];
require $argv[2];
use Alibozar\Internal\InternalServiceAuth;
use Alibozar\Checkout\HttpClient;
$token=str_repeat("s",48); $now=1700000000; $method="GET"; $path="/internal/v1/variants/42"; $caller="checkout-service"; $ts=(string)$now; $nonce=str_repeat("a",48); $body=""; $digest=hash("sha256",$body);
$canonical=$method."\n".$path."\n".$ts."\n".$caller."\n".$nonce."\n".$digest;
$sig=hash_hmac("sha256",$canonical,$token);
putenv("INTERNAL_AUTH_REPLAY_DIR=".sys_get_temp_dir()."/alibozar-phase51-test-".bin2hex(random_bytes(4)));
if(!InternalServiceAuth::verify($token,$caller,$method,$path,$caller,$ts,$nonce,$digest,$sig,$now,$body)) exit(1);
if(InternalServiceAuth::verify($token,$caller,$method,$path,$caller,$ts,$nonce,$digest,$sig,$now,$body)) exit(2); // replay rejected
if(InternalServiceAuth::verify($token,$caller,$method,$path,$caller,$ts,str_repeat("b",48),$digest,$sig,$now,$body)) exit(3);
if(InternalServiceAuth::verify($token,$caller,$method,$path,"unknown-service",$ts,str_repeat("c",48),$digest,$sig,$now,$body)) exit(4);
if(InternalServiceAuth::verify($token,$caller,$method,$path,$caller,(string)($now-61),str_repeat("d",48),$digest,$sig,$now,$body)) exit(5);
if(InternalServiceAuth::verify("short",$caller,$method,$path,$caller,$ts,str_repeat("e",48),$digest,$sig,$now,$body)) exit(6);
$other=hash_hmac("sha256","POST\n".$path."\n".$ts."\n".$caller."\n".str_repeat("f",48)."\n".$digest,$token);
if(InternalServiceAuth::verify($token,$caller,$method,$path,$caller,$ts,str_repeat("f",48),$digest,$other,$now,$body)) exit(7);
$client=new HttpClient(); $ref=new ReflectionMethod($client,"signedInternalHeaders"); $ref->setAccessible(true);
$headers=$ref->invoke($client,"GET","http://catalog-api:8090/internal/v1/variants/42",["X-Internal-Service-Token"=>$token]);
if(isset($headers["X-Internal-Service-Token"])) exit(8);
$sentTs=$headers["X-Internal-Service-Timestamp"]??""; $sentCaller=$headers["X-Internal-Service-Name"]??""; $sentSig=$headers["X-Internal-Service-Signature"]??""; $sentNonce=$headers["X-Internal-Service-Nonce"]??""; $sentDigest=$headers["X-Internal-Service-Body-SHA256"]??"";
if(!InternalServiceAuth::verify($token,"checkout-service","GET","/internal/v1/variants/42",$sentCaller,$sentTs,$sentNonce,$sentDigest,$sentSig,(int)$sentTs,"")) exit(9);
if(InternalServiceAuth::verify($token,"checkout-service","GET","/internal/v1/variants/42",$sentCaller,$sentTs,$sentNonce,$sentDigest,$sentSig,(int)$sentTs,"")) exit(10);
$body="{\"order\":42}"; $bodyDigest=hash("sha256",$body); $nonce2=str_repeat("9",48); $ts2=(string)$now;
$canonical2="POST\n/v1/internal/orders/from-checkout\n".$ts2."\n".$caller."\n".$nonce2."\n".$bodyDigest;
if(!InternalServiceAuth::verify($token,$caller,"POST","/v1/internal/orders/from-checkout",$caller,$ts2,$nonce2,$bodyDigest,hash_hmac("sha256",$canonical2,$token),$now,$body)) exit(11);
if(InternalServiceAuth::verify($token,$caller,"POST","/v1/internal/orders/from-checkout",$caller,$ts2,str_repeat("8",48),$bodyDigest,hash_hmac("sha256",$canonical2,$token),$now,"{\"order\":43}")) exit(12);
echo "phase51 signed auth + phase52 replay/body-binding tests passed\n";
' "$ROOT/src/InternalServiceAuth.php" "$ROOT/checkout-service/src/HttpClient.php"
# Every receiver and the shared caller must parse cleanly.
php -l "$ROOT/src/InternalServiceAuth.php" >/dev/null
php -l "$ROOT/catalog-service/src/InternalServiceAuth.php" >/dev/null
php -l "$ROOT/customer-service/src/InternalServiceAuth.php" >/dev/null
php -l "$ROOT/order-service/src/InternalServiceAuth.php" >/dev/null
