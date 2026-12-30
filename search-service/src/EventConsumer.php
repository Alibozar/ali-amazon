<?php
declare(strict_types=1);
namespace Alibozar\Search;
use PDO;use Throwable;
final class EventConsumer {
 public function __construct(private PDO $db,private OpenSearchClient $search){}
 public function handle(array $event):void {
  $id=(string)($event['event_id']??'');$type=(string)($event['event_type']??'');$p=$event['payload']??[];
  if($id===''||!is_array($p))throw new \InvalidArgumentException('invalid_event');
  $this->db->beginTransaction();
  try{$s=$this->db->prepare('INSERT IGNORE INTO search_event_inbox(event_id,event_type) VALUES(?,?)');$s->execute([$id,$type]);if($s->rowCount()===0){$this->db->commit();return;}
   $pid=(string)($p['product_id']??$p['id']??'');if($pid==='')throw new \InvalidArgumentException('missing_product_id');
   if($type==='catalog.product.archived'||($p['status']??'')!=='ACTIVE')$this->search->deleteProduct($pid);
   elseif(in_array($type,['catalog.product.created','catalog.product.updated','catalog.product.published'],true))$this->search->indexProduct($pid,[
    'product_id'=>$pid,'seller_id'=>(string)($p['seller_id']??''),'category_id'=>(string)($p['category_id']??''),'brand_id'=>(string)($p['brand_id']??''),
    'title'=>(string)($p['title']??''),'description'=>(string)($p['description']??''),'status'=>(string)($p['status']??'ACTIVE'),
    'sku'=>(string)($p['sku']??''),'attributes'=>is_array($p['attributes']??null)?$p['attributes']:[],'updated_at'=>(string)($p['updated_at']??gmdate('c'))
   ]);
   $this->db->commit();
  }catch(Throwable $e){$this->db->rollBack();$l=$this->db->prepare('INSERT INTO search_index_failures(event_id,event_type,error_message) VALUES(?,?,?)');$l->execute([$id,$type,substr($e->getMessage(),0,1000)]);throw $e;}
 }
}
