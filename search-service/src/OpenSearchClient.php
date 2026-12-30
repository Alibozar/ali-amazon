<?php
declare(strict_types=1);
namespace Alibozar\Search;
final class OpenSearchClient {
 private string $baseUrl; private string $index;
 public function __construct(?string $baseUrl=null, ?string $index=null) {
  $this->baseUrl=rtrim($baseUrl ?: (getenv('OPENSEARCH_URL') ?: 'http://opensearch:9200'),'/');
  $this->index=$index ?: (getenv('OPENSEARCH_INDEX') ?: 'catalog-products');
 }
 public function request(string $method,string $path,?array $body=null):array {
  $opts=['http'=>['method'=>$method,'header'=>"Content-Type: application/json\r\n",'ignore_errors'=>true,'timeout'=>8]];
  if($body!==null)$opts['http']['content']=json_encode($body,JSON_THROW_ON_ERROR);
  $raw=@file_get_contents($this->baseUrl.'/'.ltrim($path,'/'),false,stream_context_create($opts));
  if($raw===false)throw new \RuntimeException('opensearch_unavailable');
  $status=0; foreach($http_response_header??[] as $line)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$line,$m))$status=(int)$m[1];
  $data=json_decode($raw,true);
  if($status>=400||!is_array($data))throw new \RuntimeException('opensearch_http_'.$status.': '.substr($raw,0,400));
  return $data;
 }
 public function ensureIndex():void {
  try{$this->request('PUT',$this->index,['settings'=>['number_of_shards'=>1,'number_of_replicas'=>0],'mappings'=>['properties'=>[
   'product_id'=>['type'=>'keyword'],'seller_id'=>['type'=>'keyword'],'category_id'=>['type'=>'keyword'],'brand_id'=>['type'=>'keyword'],
   'title'=>['type'=>'text','fields'=>['keyword'=>['type'=>'keyword']]],'description'=>['type'=>'text'],'status'=>['type'=>'keyword'],
   'sku'=>['type'=>'keyword'],'attributes'=>['type'=>'object','enabled'=>true],'updated_at'=>['type'=>'date']
  ]]]);}catch(\RuntimeException $e){if(!str_contains($e->getMessage(),'resource_already_exists_exception'))throw $e;}
 }
 public function indexProduct(string $id,array $doc):void{$this->request('PUT',$this->index.'/_doc/'.rawurlencode($id),$doc);}
 public function deleteProduct(string $id):void{try{$this->request('DELETE',$this->index.'/_doc/'.rawurlencode($id));}catch(\RuntimeException $e){if(!str_contains($e->getMessage(),'opensearch_http_404'))throw $e;}}
 public function search(array $p):array {
  $q=trim((string)($p['q']??''));$page=max(1,min(1000,(int)($p['page']??1)));$size=max(1,min(100,(int)($p['per_page']??20)));
  $filters=[['term'=>['status'=>'ACTIVE']]];foreach(['category_id','brand_id','seller_id'] as $f)if(!empty($p[$f]))$filters[]=['term'=>[$f=>(string)$p[$f]]];
  $query=$q===''?['match_all'=>(object)[]]:['multi_match'=>['query'=>$q,'fields'=>['title^4','sku^3','description','attributes.*'],'fuzziness'=>'AUTO']];
  $sort=($p['sort']??'')==='newest'?[['updated_at'=>['order'=>'desc']]]:[['_score'=>['order'=>'desc']],['updated_at'=>['order'=>'desc']]];
  $r=$this->request('POST',$this->index.'/_search',['from'=>($page-1)*$size,'size'=>$size,'query'=>['bool'=>['must'=>[$query],'filter'=>$filters]],'sort'=>$sort,'highlight'=>['fields'=>['title'=>(object)[],'description'=>(object)[]]]]);
  $hits=$r['hits']['hits']??[];return ['items'=>array_map(fn($h)=>['id'=>$h['_id'],'score'=>$h['_score']??null,'product'=>$h['_source']??[],'highlight'=>$h['highlight']??[]],$hits),'total'=>is_array($r['hits']['total']??null)?($r['hits']['total']['value']??0):($r['hits']['total']??0),'page'=>$page,'per_page'=>$size];
 }
}
