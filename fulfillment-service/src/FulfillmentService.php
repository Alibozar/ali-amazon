<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use PDO;
use RuntimeException;
final class FulfillmentService {
    public function __construct(private PDO $db) {}

    public function create(array $input, string $key): array {
        if($key==='' || strlen($key)>128) throw new RuntimeException('invalid_idempotency_key');
        $orderId=trim((string)($input['order_id']??''));
        $recipient=trim((string)($input['recipient_name']??''));
        $phone=trim((string)($input['recipient_phone']??''));
        $address=$input['destination']??null;
        $items=$input['items']??null;
        $method=(string)($input['shipping_method']??'standard');
        if($orderId==='' || $recipient==='' || $phone==='') throw new RuntimeException('order_recipient_fields_required');
        if(!is_array($address) || !$address) throw new RuntimeException('destination_required');
        if(!is_array($items) || count($items)<1 || count($items)>100) throw new RuntimeException('items_must_contain_1_to_100_lines');
        if(!in_array($method,['standard','express','pickup','courier'],true)) throw new RuntimeException('invalid_shipping_method');

        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM fulfillment_orders WHERE order_id=? FOR UPDATE'); $q->execute([$orderId]);
            $existing=$q->fetch();
            if($existing) { $this->db->commit(); return $this->get($orderId); }

            $id=self::uuid(); $now=gmdate('Y-m-d H:i:s.u');
            $stmt=$this->db->prepare('INSERT INTO fulfillment_orders
              (id,order_id,customer_id,order_total,currency,status,shipping_method,recipient_name,recipient_phone,destination,created_at,updated_at)
              VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $total=isset($input['order_total'])?number_format((float)$input['order_total'],2,'.',''):null;
            $currency=strtoupper((string)($input['currency']??'UZS'));
            if(!preg_match('/^[A-Z]{3}$/',$currency)) throw new RuntimeException('invalid_currency');
            $stmt->execute([$id,$orderId,isset($input['customer_id'])?(int)$input['customer_id']:null,$total,$currency,'PENDING_PICKING',$method,$recipient,$phone,json_encode($address,JSON_THROW_ON_ERROR),$now,$now]);

            $ins=$this->db->prepare('INSERT INTO fulfillment_items(fulfillment_id,order_item_ref,variant_id,sku,barcode,quantity,weight_kg,created_at) VALUES(?,?,?,?,?,?,?,?)');
            foreach($items as $item) {
                foreach(['order_item_ref','variant_id','quantity'] as $f) if(!isset($item[$f])) throw new RuntimeException('item_missing_'.$f);
                $qty=filter_var($item['quantity'],FILTER_VALIDATE_INT);
                if($qty===false || $qty<1) throw new RuntimeException('invalid_item_quantity');
                $weight=isset($item['weight_kg'])?filter_var($item['weight_kg'],FILTER_VALIDATE_FLOAT):null;
                if($weight!==null && ($weight===false || $weight<0)) throw new RuntimeException('invalid_item_weight');
                $sku=isset($item['sku'])?trim((string)$item['sku']):null; $barcode=isset($item['barcode'])?trim((string)$item['barcode']):null;
                $ins->execute([$id,(string)$item['order_item_ref'],(string)$item['variant_id'],$sku?:null,$barcode?:null,$qty,$weight,$now]);
            }
            if(isset($input['customer_id']) && trim((string)$input['customer_id'])!=='') { /* retained in event snapshot for shipping handoff */ }
            $request=$this->db->prepare("UPDATE fulfillment_order_requests SET status='FULFILLMENT_CREATED',updated_at=? WHERE order_id=?");
            $request->execute([$now,$orderId]);
            $this->event($id,'fulfillment.created','fulfillment.created',['order_id'=>$orderId,'fulfillment_id'=>$id,'shipping_method'=>$method,'recipient_name'=>$recipient,'recipient_phone'=>$phone,'destination'=>$address,'customer_id'=>(string)($input['customer_id']??'')]);
            $this->db->commit();
            return $this->get($orderId);
        } catch(\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }


    /** Create a deterministic warehouse split after the fulfillment order exists.
     * Allocations must exactly cover every fulfillment item; partial plans are rejected.
     */
    public function createSplitShipments(string $orderId, array $shipments): array {
        if(count($shipments)<1 || count($shipments)>50) throw new RuntimeException('shipments_must_contain_1_to_50');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM fulfillment_orders WHERE order_id=? FOR UPDATE'); $q->execute([$orderId]); $ful=$q->fetch();
            if(!$ful) throw new RuntimeException('fulfillment_not_found');
            $itemsQ=$this->db->prepare('SELECT id,order_item_ref,variant_id,sku,barcode,quantity,weight_kg FROM fulfillment_items WHERE fulfillment_id=? ORDER BY id FOR UPDATE');
            $itemsQ->execute([$ful['id']]); $items=$itemsQ->fetchAll();
            if(!$items) throw new RuntimeException('fulfillment_items_missing');
            $byRef=[]; foreach($items as $item) { if(isset($byRef[$item['order_item_ref']])) throw new RuntimeException('duplicate_order_item_ref'); $byRef[$item['order_item_ref']]=$item; }
            $allocated=[]; $normal=[]; $warehouses=[];
            foreach($shipments as $shipment) {
                if(!is_array($shipment)) throw new RuntimeException('invalid_shipment');
                $warehouse=trim((string)($shipment['warehouse_id']??'')); $lines=$shipment['items']??null;
                if($warehouse==='' || strlen($warehouse)>64 || !is_array($lines) || count($lines)<1) throw new RuntimeException('warehouse_and_items_required');
                if(isset($warehouses[$warehouse])) throw new RuntimeException('duplicate_warehouse_in_split_plan'); $warehouses[$warehouse]=true;
                foreach($lines as $line) {
                    $ref=(string)($line['order_item_ref']??''); $qty=filter_var($line['quantity']??null,FILTER_VALIDATE_INT);
                    if(!isset($byRef[$ref]) || $qty===false || $qty<1) throw new RuntimeException('invalid_shipment_item_allocation');
                    $allocated[$ref]=($allocated[$ref]??0)+$qty;
                    if($allocated[$ref]>(int)$byRef[$ref]['quantity']) throw new RuntimeException('shipment_allocation_exceeds_order_quantity');
                    $normal[]=['warehouse_id'=>$warehouse,'item_id'=>(int)$byRef[$ref]['id'],'ref'=>$ref,'quantity'=>$qty,'weight_kg'=>$byRef[$ref]['weight_kg']??null,'sku'=>$byRef[$ref]['sku']??null,'barcode'=>$byRef[$ref]['barcode']??null];
                }
            }
            foreach($byRef as $ref=>$item) if(($allocated[$ref]??0)!==(int)$item['quantity']) throw new RuntimeException('shipment_allocations_must_exactly_cover_fulfillment_items');
            $canonical=$normal; usort($canonical,static fn($a,$b)=>[$a['warehouse_id'],$a['ref']]<=>[$b['warehouse_id'],$b['ref']]);
            $planHash=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR));
            $existing=$this->db->prepare('SELECT id,split_plan_hash FROM fulfillment_orders WHERE id=? FOR UPDATE'); $existing->execute([$ful['id']]); $existingRow=$existing->fetch();
            if(!empty($existingRow['split_plan_hash'])) {
                if(!hash_equals((string)$existingRow['split_plan_hash'],$planHash)) throw new RuntimeException('split_plan_already_exists_with_different_allocations');
                $this->db->commit(); return ['fulfillment_id'=>$ful['id'],'shipments'=>$this->shipmentDetails($ful['id'])];
            }
            $now=gmdate('Y-m-d H:i:s.u'); $created=[]; $shipmentIds=[];
            foreach($shipments as $shipment) {
                $sid=self::uuid(); $warehouse=(string)$shipment['warehouse_id']; $number='AB-SHP-'.strtoupper(substr(str_replace('-','',$sid),0,12));
                $ins=$this->db->prepare("INSERT INTO fulfillment_shipments(id,fulfillment_id,warehouse_id,shipment_number,status,created_at,updated_at) VALUES(?,?,?,?,'PENDING_PICKING',?,?)");
                $ins->execute([$sid,$ful['id'],$warehouse,$number,$now,$now]); $shipmentIds[$warehouse]=$sid;
                $created[]=['shipment_id'=>$sid,'shipment_number'=>$number,'warehouse_id'=>$warehouse,'status'=>'PENDING_PICKING','items'=>[]];
            }
            $lineIns=$this->db->prepare('INSERT INTO fulfillment_shipment_items(shipment_id,fulfillment_item_id,quantity,created_at) VALUES(?,?,?,?)');
            foreach($normal as $line) $lineIns->execute([$shipmentIds[$line['warehouse_id']],$line['item_id'],$line['quantity'],$now]);
            foreach($created as &$shipment) {
                $shipment['items']=array_values(array_map(static fn($x)=>['order_item_ref'=>$x['ref'],'quantity'=>$x['quantity'],'weight_kg'=>$x['weight_kg'],'sku'=>$x['sku'],'barcode'=>$x['barcode']],array_filter($normal,static fn($x)=>$x['warehouse_id']===$shipment['warehouse_id'])));
                $this->event($ful['id'],'fulfillment.shipment.created','fulfillment.shipment.created',[
                    'order_id'=>$orderId,'fulfillment_id'=>$ful['id'],'shipment_id'=>$shipment['shipment_id'],'shipment_number'=>$shipment['shipment_number'],
                    'warehouse_id'=>$shipment['warehouse_id'],'customer_id'=>$ful['customer_id'],'order_total'=>$ful['order_total'],'currency'=>$ful['currency'],
                    'shipping_method'=>$ful['shipping_method'],'recipient_name'=>$ful['recipient_name'],'recipient_phone'=>$ful['recipient_phone'],
                    'destination'=>json_decode((string)$ful['destination'],true),'items'=>$shipment['items']
                ]);
            } unset($shipment);
            $this->db->prepare('UPDATE fulfillment_orders SET split_plan_hash=?,updated_at=? WHERE id=?')->execute([$planHash,$now,$ful['id']]);
            $this->db->commit(); return ['fulfillment_id'=>$ful['id'],'shipments'=>$created];
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function shipmentDetails(string $fulfillmentId): array {
        $q=$this->db->prepare('SELECT id,warehouse_id,shipment_number,status,created_at,updated_at FROM fulfillment_shipments WHERE fulfillment_id=? ORDER BY created_at,warehouse_id'); $q->execute([$fulfillmentId]); $rows=$q->fetchAll();
        $items=$this->db->prepare('SELECT fi.order_item_ref,fi.variant_id,fi.sku,fi.barcode,fsi.quantity,fi.weight_kg FROM fulfillment_shipment_items fsi JOIN fulfillment_items fi ON fi.id=fsi.fulfillment_item_id WHERE fsi.shipment_id=? ORDER BY fsi.id');
        foreach($rows as &$row) { $items->execute([$row['id']]); $row['items']=$items->fetchAll(); } unset($row); return $rows;
    }

    public function pending(): array {
        $q=$this->db->query("SELECT order_id,source_event_id,status,received_at,updated_at FROM fulfillment_order_requests WHERE status='AWAITING_DELIVERY_DETAILS' ORDER BY received_at");
        return ['items'=>$q->fetchAll()];
    }

    public function get(string $orderId): array {
        $q=$this->db->prepare('SELECT * FROM fulfillment_orders WHERE order_id=?'); $q->execute([$orderId]); $row=$q->fetch();
        if(!$row) throw new RuntimeException('fulfillment_not_found');
        $i=$this->db->prepare('SELECT * FROM fulfillment_items WHERE fulfillment_id=? ORDER BY id'); $i->execute([$row['id']]);
        $row['items']=$i->fetchAll();
        $p=$this->db->prepare('SELECT * FROM fulfillment_packages WHERE fulfillment_id=? ORDER BY package_number'); $p->execute([$row['id']]);
        $row['packages']=$p->fetchAll();
        $e=$this->db->prepare('SELECT * FROM shipment_events WHERE fulfillment_id=? ORDER BY occurred_at'); $e->execute([$row['id']]);
        $row['tracking_events']=$e->fetchAll();
        $row['shipments']=$this->shipmentDetails((string)$row['id']);
        return $row;
    }

    public function transition(string $orderId,string $to,string $note=''): array {
        $allowed=[
          'PENDING_PICKING'=>['PICKING'],
          'PICKING'=>['PICKED'],
          'PICKED'=>['PACKING'],
          'PACKING'=>['PACKED'],
          'PACKED'=>['READY_FOR_HANDOVER'],
          'READY_FOR_HANDOVER'=>['SHIPPED','CANCELLED'],
          'SHIPPED'=>['IN_TRANSIT','DELIVERED','DELIVERY_FAILED','RETURNING'],
          'IN_TRANSIT'=>['DELIVERED','DELIVERY_FAILED','RETURNING'],
          'DELIVERY_FAILED'=>['IN_TRANSIT','RETURNING'],
          'RETURNING'=>['RETURNED']
        ];
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM fulfillment_orders WHERE order_id=? FOR UPDATE'); $q->execute([$orderId]); $row=$q->fetch();
            if(!$row) throw new RuntimeException('fulfillment_not_found');
            $from=$row['status'];
            if(!in_array($to,$allowed[$from]??[],true)) throw new RuntimeException('invalid_status_transition');
            $u=$this->db->prepare('UPDATE fulfillment_orders SET status=?,updated_at=? WHERE id=?');
            $u->execute([$to,gmdate('Y-m-d H:i:s.u'),$row['id']]);
            $this->track($row['id'],$to,$note);
            $type=$to==='DELIVERED'?'fulfillment.delivered':($to==='SHIPPED'?'fulfillment.shipped':'fulfillment.status_changed');
            $this->event($row['id'],$type,$type,['order_id'=>$orderId,'fulfillment_id'=>$row['id'],'from_status'=>$from,'status'=>$to,'note'=>$note]);
            $this->db->commit();
            return $this->get($orderId);
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function addTracking(string $orderId,string $carrier,string $tracking): array {
        if($carrier==='' || $tracking==='') throw new RuntimeException('carrier_and_tracking_required');
        $q=$this->db->prepare('UPDATE fulfillment_orders SET carrier_code=?,tracking_number=?,updated_at=? WHERE order_id=?');
        $q->execute([$carrier,$tracking,gmdate('Y-m-d H:i:s.u'),$orderId]);
        if($q->rowCount()===0 && !$this->exists($orderId)) throw new RuntimeException('fulfillment_not_found');
        return $this->get($orderId);
    }

    private function track(string $id,string $code,string $note): void {
        $q=$this->db->prepare('INSERT INTO shipment_events(fulfillment_id,event_code,event_note,occurred_at) VALUES(?,?,?,?)');
        $q->execute([$id,$code,$note,gmdate('Y-m-d H:i:s.u')]);
    }
    private function event(string $id,string $type,string $route,array $data): void {
        $eventId=self::uuid(); $payload=['event_id'=>$eventId,'event_type'=>$type,'occurred_at'=>gmdate(DATE_ATOM),'data'=>$data];
        $q=$this->db->prepare('INSERT INTO fulfillment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)');
        $q->execute([$eventId,$id,$type,$route,json_encode($payload,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s.u')]);
    }
    private function exists(string $id): bool { $q=$this->db->prepare('SELECT 1 FROM fulfillment_orders WHERE order_id=?'); $q->execute([$id]); return (bool)$q->fetchColumn(); }
    private static function uuid(): string {
        $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128);
        $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
}
