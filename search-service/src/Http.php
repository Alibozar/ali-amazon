<?php
declare(strict_types=1);
namespace Alibozar\Search;
use Throwable;
final class Http {
 public function __construct(private OpenSearchClient $client){}
 public function dispatch():void{
  header('Content-Type: application/json; charset=utf-8');
  try{$m=$_SERVER['REQUEST_METHOD']??'GET';$p=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
   if($m==='GET'&&$p==='/health'){$this->client->request('GET','/');echo json_encode(['status'=>'ok','service'=>'search','engine'=>'opensearch']);return;}
   if($m==='GET'&&$p==='/v1/search'){echo json_encode($this->client->search($_GET),JSON_UNESCAPED_UNICODE);return;}
   http_response_code(404);echo json_encode(['error'=>'route_not_found']);
  }catch(Throwable $e){http_response_code(503);echo json_encode(['error'=>'search_unavailable','detail'=>$e->getMessage()]);}
 }
}
