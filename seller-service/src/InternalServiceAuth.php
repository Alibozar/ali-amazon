<?php
declare(strict_types=1);

final class SellerInternalServiceAuth {
 public static function verify(string $token,string $caller,string $method,string $path,string $body=''):bool {
  if(strlen($token)<32||$caller!=='catalog-service')return false;
  $name=(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NAME']??'');
  $timestamp=(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_TIMESTAMP']??'');
  $nonce=(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_NONCE']??'');
  $digest=(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_BODY_SHA256']??'');
  $signature=(string)($_SERVER['HTTP_X_INTERNAL_SERVICE_SIGNATURE']??'');
  if(!hash_equals($caller,$name)||!ctype_digit($timestamp)||abs(time()-(int)$timestamp)>60)return false;
  if(!preg_match('/^[a-f0-9]{32,128}$/',$nonce)||!preg_match('/^[a-f0-9]{64}$/',$digest)||!preg_match('/^[a-f0-9]{64}$/',$signature))return false;
  if(!hash_equals(hash('sha256',$body),$digest))return false;
  $canonical=strtoupper($method)."\n".$path."\n".$timestamp."\n".$caller."\n".$nonce."\n".$digest;
  if(!hash_equals(hash_hmac('sha256',$canonical,$token),$signature))return false;
  $dir=getenv('INTERNAL_AUTH_REPLAY_DIR')?:sys_get_temp_dir().'/alibozar-seller-internal-auth';
  if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))return false;
  $lock=@fopen($dir.'/.lock','c');if($lock===false||!flock($lock,LOCK_EX)){if(is_resource($lock))fclose($lock);return false;}
  try{$key=hash('sha256',$caller."\n".$nonce);$file=$dir.'/'.$key.'.nonce';if(is_file($file))return false;$h=@fopen($file,'x');if($h===false)return false;fwrite($h,$timestamp);fflush($h);fclose($h);@chmod($file,0600);foreach(glob($dir.'/*.nonce')?:[] as $old){$v=@file_get_contents($old);if($v===false||(int)$v<time()-120)@unlink($old);}return true;}
  finally{flock($lock,LOCK_UN);fclose($lock);}
 }
}
