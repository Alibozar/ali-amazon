<?php
declare(strict_types=1);
namespace Alibozar\Checkout;
final class HttpClient {
  private function signedInternalHeaders(string $method,string $url,array $headers,string $body=''): array {
    $token=(string)($headers['X-Internal-Service-Token']??'');
    if($token==='') return $headers;
    if(strlen($token)<32) throw new \RuntimeException('internal_service_token_too_short');
    $path=(string)(parse_url($url,PHP_URL_PATH)?:'/');
    $caller='checkout-service'; $timestamp=(string)time(); $nonce=bin2hex(random_bytes(24));
    $bodyDigest=hash('sha256',$body);
    $canonical=strtoupper($method)."\n".$path."\n".$timestamp."\n".$caller."\n".$nonce."\n".$bodyDigest;
    $headers['X-Internal-Service-Name']=$caller;
    $headers['X-Internal-Service-Timestamp']=$timestamp;
    $headers['X-Internal-Service-Nonce']=$nonce;
    $headers['X-Internal-Service-Body-SHA256']=$bodyDigest;
    $headers['X-Internal-Service-Signature']=hash_hmac('sha256',$canonical,$token);
    unset($headers['X-Internal-Service-Token']);
    return $headers;
  }
  private function streamOptions(string $url, array $http): array {
    $options=['http'=>$http];
    $enabled=strtolower((string)(getenv('ALIBOZAR_MTLS_ENABLED')?:'false'))==='true';
    if (!$enabled) return $options;
    if (strtolower((string)parse_url($url,PHP_URL_SCHEME)) !== 'https') {
      throw new \RuntimeException('mtls_requires_https_upstream');
    }
    $ca=(string)(getenv('MTLS_CA_FILE')?:'');
    $cert=(string)(getenv('MTLS_CLIENT_CERT')?:'');
    $key=(string)(getenv('MTLS_CLIENT_KEY')?:'');
    foreach ([$ca,$cert,$key] as $file) {
      if ($file==='' || !is_file($file) || !is_readable($file)) throw new \RuntimeException('mtls_client_material_unavailable');
    }
    $host=(string)parse_url($url,PHP_URL_HOST);
    if ($host==='') throw new \RuntimeException('mtls_upstream_host_missing');
    $options['ssl']=[
      'cafile'=>$ca, 'local_cert'=>$cert, 'local_pk'=>$key,
      'verify_peer'=>true, 'verify_peer_name'=>true, 'allow_self_signed'=>false,
      'peer_name'=>$host, 'SNI_enabled'=>true, 'disable_compression'=>true,
    ];
    return $options;
  }
  public function get(string $url,array $headers=[]): array {
    $headers=$this->signedInternalHeaders('GET',$url,$headers,'');
    $h="Accept: application/json\r\n";foreach($headers as $k=>$v)$h.=$k.": ".$v."\r\n";
    $ctx=stream_context_create($this->streamOptions($url,['method'=>'GET','header'=>$h,'timeout'=>6,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0]));
    $raw=@file_get_contents($url,false,$ctx);if($raw===false)throw new \RuntimeException('dependency_unavailable');
    $status=0;foreach($http_response_header??[] as $line)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$line,$m))$status=(int)$m[1];
    $data=json_decode($raw,true);if($status>=400||!is_array($data))throw new \RuntimeException('dependency_http_'.$status);
    return $data;
  }
  public function post(string $url,array $body,array $headers=[]): array {
    $payload=json_encode($body,JSON_THROW_ON_ERROR);
    $headers=$this->signedInternalHeaders('POST',$url,$headers,$payload);
    $h="Content-Type: application/json\r\n";foreach($headers as $k=>$v)$h.=$k.": ".$v."\r\n";
    $ctx=stream_context_create($this->streamOptions($url,['method'=>'POST','header'=>$h,'content'=>$payload,'timeout'=>8,'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0]));
    $raw=@file_get_contents($url,false,$ctx);if($raw===false)throw new \RuntimeException('dependency_unavailable');
    $status=0;foreach($http_response_header??[] as $line)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$line,$m))$status=(int)$m[1];
    $data=json_decode($raw,true);if($status>=400||!is_array($data))throw new \RuntimeException('dependency_http_'.$status.':'.substr($raw,0,300));
    return $data;
  }
}
