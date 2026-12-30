<?php
declare(strict_types=1);
namespace Alibozar\Order;
use PDO;
use RuntimeException;
final class OrderService {
    public function __construct(private PDO $db) {}

    public function create(array $input, string $idempotencyKey): array {
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 128) throw new RuntimeException('invalid_idempotency_key');
        $customerId = trim((string)($input['customer_id'] ?? ''));
        $currency = strtoupper((string)($input['currency'] ?? 'UZS'));
        $items = $input['items'] ?? null;
        $shippingAmount = filter_var($input['shipping_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($shippingAmount === false || $shippingAmount < 0) throw new RuntimeException('invalid_shipping_amount');
        $checkoutId = trim((string)($input['checkout_id'] ?? ''));
        $expectedTotal = filter_var($input['total_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($customerId === '') throw new RuntimeException('customer_id_required');
        if (!preg_match('/^[A-Z]{3}$/', $currency)) throw new RuntimeException('invalid_currency');
        if (!is_array($items) || count($items) < 1 || count($items) > 100) throw new RuntimeException('items_must_contain_1_to_100_lines');

        $this->db->beginTransaction();
        try {
            $existing=$this->db->prepare('SELECT * FROM orders WHERE idempotency_key=?');
            $existing->execute([$idempotencyKey]);
            $row=$existing->fetch();
            if ($row) { $this->db->commit(); return $this->get($row['id']); }

            $id=self::uuid();
            $number='AB-'.gmdate('Ymd').'-'.strtoupper(substr(str_replace('-', '', $id),0,10));
            $subtotal=0.0; $normalised=[];
            foreach ($items as $item) {
                foreach (['product_id','variant_id','seller_id','warehouse_id','product_name','quantity','unit_price'] as $field) {
                    if (!isset($item[$field]) || $item[$field] === '') throw new RuntimeException('item_missing_'.$field);
                }
                $qty=filter_var($item['quantity'], FILTER_VALIDATE_INT);
                $price=filter_var($item['unit_price'], FILTER_VALIDATE_FLOAT);
                if ($qty === false || $qty < 1 || $qty > 100000) throw new RuntimeException('invalid_item_quantity');
                if ($price === false || $price < 0) throw new RuntimeException('invalid_unit_price');
                $line=round($qty*$price,2); $subtotal=round($subtotal+$line,2);
                $mode=(string)($item['allocation_mode']??'single'); if(!in_array($mode,['single','multi'],true)) throw new RuntimeException('invalid_allocation_mode');
                $candidates=$item['warehouse_candidates']??[$item['warehouse_id']]; if(!is_array($candidates)||count($candidates)<1||count($candidates)>50) throw new RuntimeException('invalid_warehouse_candidates');
                $candidates=array_values(array_unique(array_filter(array_map('strval',$candidates),static fn($v)=>$v!=='')));
                if(!$candidates||!in_array((string)$item['warehouse_id'],$candidates,true)) throw new RuntimeException('preferred_warehouse_must_be_allowed');
                $normalised[]=[
                    'product_id'=>(string)$item['product_id'],'variant_id'=>(string)$item['variant_id'],
                    'seller_id'=>(string)$item['seller_id'],'warehouse_id'=>(string)$item['warehouse_id'],'warehouse_candidates'=>$candidates,'allocation_mode'=>$mode,
                    'product_name_snapshot'=>(string)$item['product_name'],
                    'sku_snapshot'=>isset($item['sku'])?(string)$item['sku']:null,
                    'quantity'=>$qty,'unit_price'=>number_format($price,2,'.',''),
                    'line_total'=>number_format($line,2,'.','')
                ];
            }

            $total=round($subtotal+(float)$shippingAmount,2);
            if ($expectedTotal !== false && $expectedTotal !== null && abs((float)$expectedTotal-$total)>0.009) throw new RuntimeException('checkout_total_mismatch');
            $now=gmdate('Y-m-d H:i:s.u');
            $stmt=$this->db->prepare('INSERT INTO orders
                (id,order_number,customer_id,checkout_id,status,currency,subtotal,shipping_amount,total,idempotency_key,created_at,updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$id,$number,$customerId,($checkoutId!==''?$checkoutId:null),'PENDING_INVENTORY',$currency,
                number_format($subtotal,2,'.',''),number_format((float)$shippingAmount,2,'.',''),number_format($total,2,'.',''),$idempotencyKey,$now,$now]);

            $ins=$this->db->prepare('INSERT INTO order_items
                (order_id,product_id,variant_id,seller_id,warehouse_id,warehouse_candidates,allocation_mode,product_name_snapshot,sku_snapshot,quantity,unit_price,line_total,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach($normalised as $line) $ins->execute([$id,$line['product_id'],$line['variant_id'],$line['seller_id'],
                $line['warehouse_id'],json_encode($line['warehouse_candidates'],JSON_THROW_ON_ERROR),$line['allocation_mode'],$line['product_name_snapshot'],$line['sku_snapshot'],$line['quantity'],
                $line['unit_price'],$line['line_total'],$now]);

            $this->history($id,null,'PENDING_INVENTORY','Order created');
            $eventId=self::uuid();
            $payload=['event_id'=>$eventId,'event_type'=>'order.inventory_reservation_requested',
                'occurred_at'=>gmdate(DATE_ATOM),'data'=>['order_id'=>$id,'order_number'=>$number,
                'customer_id'=>$customerId,'currency'=>$currency,'amount'=>number_format($total,2,'.',''),'subtotal'=>number_format($subtotal,2,'.',''),'shipping_amount'=>number_format((float)$shippingAmount,2,'.',''),'checkout_id'=>$checkoutId,
                'items'=>array_map(fn($x)=>[
                    'product_id'=>$x['product_id'],'variant_id'=>$x['variant_id'],'seller_id'=>$x['seller_id'],
                    'warehouse_id'=>$x['warehouse_id'],'warehouse_candidates'=>$x['warehouse_candidates'],'allocation_mode'=>$x['allocation_mode'],'product_name'=>$x['product_name_snapshot'],
                    'quantity'=>$x['quantity'],'unit_price'=>$x['unit_price'],'sku'=>$x['sku_snapshot']
                ],$normalised)]];
            $out=$this->db->prepare('INSERT INTO order_outbox (id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES (?,?,?,?,?,?)');
            $out->execute([$eventId,$id,'order.inventory_reservation_requested','order.inventory_reservation_requested',
                json_encode($payload,JSON_THROW_ON_ERROR),$now]);
            $this->db->commit();
            return $this->get($id);
        } catch (\Throwable $e) {
            if($this->db->inTransaction()) $this->db->rollBack();
            if($e instanceof \PDOException && (string)$e->getCode()==='23000') {
                $q=$this->db->prepare('SELECT id FROM orders WHERE idempotency_key=?'); $q->execute([$idempotencyKey]);
                $found=$q->fetchColumn(); if($found) return $this->get((string)$found);
            }
            throw $e;
        }
    }

    public function list(array $query=[]): array {
        $limit=max(1,min(100,(int)($query['limit']??50)));
        $offset=max(0,(int)($query['offset']??0));
        $status=trim((string)($query['status']??''));
        $sql='SELECT id,order_number,customer_id,status,currency,subtotal,total,created_at,updated_at FROM orders';
        $params=[];
        if($status!==''){$sql.=' WHERE status=?';$params[]=$status;}
        $sql.=' ORDER BY created_at DESC LIMIT '.$limit.' OFFSET '.$offset;
        $q=$this->db->prepare($sql);$q->execute($params);
        return ['items'=>$q->fetchAll(),'limit'=>$limit,'offset'=>$offset];
    }

    /** Return only orders owned by the authenticated customer. */
    public function listForCustomer(string $customerId, array $query=[]): array {
        if ($customerId === '') throw new RuntimeException('customer_id_required');
        $limit=max(1,min(100,(int)($query['limit']??50)));
        $offset=max(0,(int)($query['offset']??0));
        $status=trim((string)($query['status']??''));
        $sql='SELECT id,order_number,customer_id,status,currency,subtotal,total,created_at,updated_at FROM orders WHERE customer_id=?';
        $params=[$customerId];
        if($status!==''){$sql.=' AND status=?';$params[]=$status;}
        $sql.=' ORDER BY created_at DESC LIMIT '.$limit.' OFFSET '.$offset;
        $q=$this->db->prepare($sql);$q->execute($params);
        return ['items'=>$q->fetchAll(),'limit'=>$limit,'offset'=>$offset];
    }

    /** Reject cross-customer order reads even when an order ID is known. */
    public function getForCustomer(string $id, string $customerId): array {
        if ($customerId === '') throw new RuntimeException('customer_id_required');
        $q=$this->db->prepare('SELECT customer_id FROM orders WHERE id=?');
        $q->execute([$id]);
        $owner=$q->fetchColumn();
        if ($owner === false) throw new RuntimeException('order_not_found');
        if (!hash_equals((string)$owner,$customerId)) throw new RuntimeException('order_not_found');
        return $this->get($id);
    }

    public function get(string $id): array {
        $q=$this->db->prepare('SELECT * FROM orders WHERE id=?'); $q->execute([$id]); $order=$q->fetch();
        if(!$order) throw new RuntimeException('order_not_found');
        $i=$this->db->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id'); $i->execute([$id]);
        $order['items']=$i->fetchAll(); return $order;
    }

    private function history(string $id, ?string $from, string $to, string $reason): void {
        $q=$this->db->prepare('INSERT INTO order_status_history(order_id,from_status,to_status,reason,created_at) VALUES(?,?,?,?,?)');
        $q->execute([$id,$from,$to,$reason,gmdate('Y-m-d H:i:s.u')]);
    }
    private static function uuid(): string {
        $b=random_bytes(16); $b[6]=chr((ord($b[6])&0x0f)|0x40); $b[8]=chr((ord($b[8])&0x3f)|0x80);
        $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20);
    }
}
