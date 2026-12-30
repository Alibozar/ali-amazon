<?php
declare(strict_types=1);
namespace Alibozar\Wms;

use PDO;
use RuntimeException;
use Throwable;

final class ReservationService
{
    public function __construct(private PDO $db, private int $ttlMinutes=15) {}

    /** Reserve exact quantity and allocate it to FIFO/FEFO batches atomically. */
    public function reserve(string $variantId,string $warehouseId,int $quantity,string $cartRef,
        string $idempotencyKey,string $strategy='FIFO'): array
    {
        if ($quantity<1) throw new RuntimeException('quantity_must_be_positive');
        if ($idempotencyKey==='') throw new RuntimeException('idempotency_key_required');
        if (!in_array($strategy,['FIFO','FEFO'],true)) throw new RuntimeException('unsupported_allocation_strategy');
        $this->db->beginTransaction();
        try {
            // Idempotency is checked before changing any balance. A key cannot represent two requests.
            $q=$this->db->prepare('SELECT * FROM reservations WHERE idempotency_key=? FOR UPDATE');
            $q->execute([$idempotencyKey]); $same=$q->fetch();
            if ($same) {
                if ($same['variant_id']!==$variantId || $same['warehouse_id']!==$warehouseId ||
                    $same['cart_ref']!==$cartRef || (int)$same['quantity']!==$quantity) {
                    throw new RuntimeException('idempotency_key_conflict');
                }
                $this->db->commit();
                return $this->serialize($same);
            }

            $q=$this->db->prepare('SELECT quantity_total,quantity_reserved FROM inventory_balances WHERE variant_id=? AND warehouse_id=? FOR UPDATE');
            $q->execute([$variantId,$warehouseId]); $balance=$q->fetch();
            if (!$balance) throw new RuntimeException('inventory_not_found');

            // Expire this cart's stale reservation before computing the delta.
            $q=$this->db->prepare("SELECT * FROM reservations WHERE cart_ref=? AND variant_id=? AND warehouse_id=? AND status='active' FOR UPDATE");
            $q->execute([$cartRef,$variantId,$warehouseId]); $old=$q->fetch();
            if ($old && strtotime($old['expires_at'].' UTC')<=time()) {
                $this->releaseLocked($old,'expired'); $old=null;
                $q=$this->db->prepare('SELECT quantity_total,quantity_reserved FROM inventory_balances WHERE variant_id=? AND warehouse_id=? FOR UPDATE');
                $q->execute([$variantId,$warehouseId]); $balance=$q->fetch();
            }

            $oldQty=(int)($old['quantity']??0);
            $available=(int)$balance['quantity_total']-(int)$balance['quantity_reserved']+$oldQty;
            if ($quantity>$available) throw new RuntimeException('insufficient_stock');

            if ($old) {
                // Restore old allocations to their original batches before allocating the new quantity.
                $this->restoreAllocations((int)$old['id']);
                $this->db->prepare('UPDATE inventory_balances SET quantity_reserved=quantity_reserved-? WHERE variant_id=? AND warehouse_id=?')
                    ->execute([$oldQty,$variantId,$warehouseId]);
                $this->db->prepare("UPDATE reservations SET status='released',released_at=UTC_TIMESTAMP() WHERE id=?")->execute([$old['id']]);
            }

            $allocations=$this->allocateBatches($variantId,$warehouseId,$quantity,$strategy);
            $expires=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))
                ->modify('+'.$this->ttlMinutes.' minutes')->format('Y-m-d H:i:s');
            $ins=$this->db->prepare("INSERT INTO reservations(variant_id,warehouse_id,cart_ref,quantity,status,expires_at,idempotency_key)
                VALUES(?,?,?,?,'active',?,?)");
            $ins->execute([$variantId,$warehouseId,$cartRef,$quantity,$expires,$idempotencyKey]);
            $id=(int)$this->db->lastInsertId();

            $this->db->prepare('UPDATE inventory_balances SET quantity_reserved=quantity_reserved+? WHERE variant_id=? AND warehouse_id=?')
                ->execute([$quantity,$variantId,$warehouseId]);
            $link=$this->db->prepare('INSERT INTO reservation_batch_allocations(reservation_id,batch_id,quantity) VALUES(?,?,?)');
            foreach($allocations as $a) $link->execute([$id,$a['batch_id'],$a['quantity']]);
            $this->outbox('wms.reservation.created',['reservation_id'=>(string)$id,'variant_id'=>$variantId,
                'warehouse_id'=>$warehouseId,'quantity'=>$quantity,'expires_at'=>$expires]);
            $this->db->commit();
            return ['id'=>(string)$id,'status'=>'active','quantity'=>$quantity,'expires_at'=>$expires,'allocation_strategy'=>$strategy];
        } catch(Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /**
     * Best-effort multi-warehouse allocation. Each warehouse reservation is atomic;
     * the group is compensated if aggregate stock is insufficient or a later call fails.
     * The caller must persist the returned reservation IDs in its Saga state.
     */
    public function reserveAcrossWarehouses(string $variantId,int $quantity,string $cartRef,
        string $idempotencyKey,string $strategy='FIFO',?string $preferredWarehouseId=null,array $allowedWarehouseIds=[]): array
    {
        if ($quantity<1) throw new RuntimeException('quantity_must_be_positive');
        if ($idempotencyKey==='') throw new RuntimeException('idempotency_key_required');
        if (!in_array($strategy,['FIFO','FEFO'],true)) throw new RuntimeException('unsupported_allocation_strategy');
        $sql="SELECT b.warehouse_id,(b.quantity_total-b.quantity_reserved) AS available,
                COALESCE(r.priority,1000) AS priority
            FROM inventory_balances b
            LEFT JOIN warehouse_allocation_rules r ON r.warehouse_id=b.warehouse_id AND r.enabled=1
            WHERE b.variant_id=? AND b.quantity_total>b.quantity_reserved
            ORDER BY CASE WHEN b.warehouse_id=? THEN 0 ELSE 1 END,COALESCE(r.priority,1000) ASC,
                (b.quantity_total-b.quantity_reserved) DESC,b.warehouse_id ASC";
        $q=$this->db->prepare($sql); $q->execute([$variantId,$preferredWarehouseId??'']);
        $warehouses=$q->fetchAll();
        if($allowedWarehouseIds){$allow=array_fill_keys(array_map('strval',$allowedWarehouseIds),true);$warehouses=array_values(array_filter($warehouses,static fn($w)=>isset($allow[(string)$w['warehouse_id']])));}
        $remaining=$quantity; $created=[];
        try {
            foreach($warehouses as $w) {
                if($remaining<=0) break;
                $take=min($remaining,(int)$w['available']);
                if($take<=0) continue;
                $warehouse=(string)$w['warehouse_id'];
                $r=$this->reserve($variantId,$warehouse,$take,$cartRef,
                    substr($idempotencyKey.':'.hash('sha256',$warehouse),0,128),$strategy);
                $created[]=['reservation_id'=>$r['id'],'variant_id'=>$variantId,
                    'warehouse_id'=>$warehouse,'quantity'=>$take,'status'=>$r['status']];
                $remaining-=$take;
            }
            if($remaining>0) throw new RuntimeException('insufficient_stock_across_warehouses');
            return ['variant_id'=>$variantId,'requested_quantity'=>$quantity,
                'allocated_quantity'=>$quantity,'allocation_strategy'=>$strategy,'reservations'=>$created];
        } catch(Throwable $e) {
            $failedReleases=[];
            foreach($created as $r) {
                try { $this->release((string)$r['reservation_id']); }
                catch(Throwable $releaseError) { $failedReleases[]=(string)$r['reservation_id']; }
            }
            if($failedReleases) {
                throw new RuntimeException('multi_warehouse_compensation_failed:'.implode(',',$failedReleases),0,$e);
            }
            throw $e;
        }
    }

    public function release(string $id): array
    {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=?'); $q->execute([$id]); $r=$q->fetch();
            if(!$r) throw new RuntimeException('reservation_not_found');
            $q=$this->db->prepare('SELECT variant_id FROM inventory_balances WHERE variant_id=? AND warehouse_id=? FOR UPDATE');
            $q->execute([$r['variant_id'],$r['warehouse_id']]);
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=? FOR UPDATE'); $q->execute([$id]); $r=$q->fetch();
            if($r['status']==='active') $this->releaseLocked($r,'released');
            $this->db->commit();
            return ['id'=>(string)$id,'status'=>$r['status']==='active'?'released':$r['status']];
        } catch(Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    /** Commit a reservation: decrement physical balance and allocated batches exactly once. */
    public function commit(string $id): array
    {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=?'); $q->execute([$id]); $r=$q->fetch();
            if(!$r) throw new RuntimeException('reservation_not_found');
            $q=$this->db->prepare('SELECT quantity_total,quantity_reserved FROM inventory_balances WHERE variant_id=? AND warehouse_id=? FOR UPDATE');
            $q->execute([$r['variant_id'],$r['warehouse_id']]); $balance=$q->fetch();
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=? FOR UPDATE'); $q->execute([$id]); $r=$q->fetch();
            if($r['status']==='committed') { $this->db->commit(); return ['id'=>(string)$id,'status'=>'committed']; }
            if($r['status']!=='active') throw new RuntimeException('reservation_not_active');
            if(strtotime($r['expires_at'].' UTC')<=time()) { $this->releaseLocked($r,'expired'); $this->db->commit(); throw new RuntimeException('reservation_expired'); }
            if(!$balance || (int)$balance['quantity_total']<(int)$r['quantity'] ||
                (int)$balance['quantity_reserved']<(int)$r['quantity']) throw new RuntimeException('inventory_invariant_violation');

            $q=$this->db->prepare('SELECT a.batch_id,a.quantity,b.quantity_on_hand FROM reservation_batch_allocations a
                JOIN stock_batches b ON b.id=a.batch_id WHERE a.reservation_id=? ORDER BY b.id FOR UPDATE');
            $q->execute([$id]); $alloc=$q->fetchAll(); $sum=0;
            foreach($alloc as $a) {
                if((int)$a['quantity_on_hand']<(int)$a['quantity']) throw new RuntimeException('batch_stock_conflict');
                $sum+=(int)$a['quantity'];
            }
            if($sum!==(int)$r['quantity']) throw new RuntimeException('reservation_batch_allocation_mismatch');

            foreach($alloc as $a) {
                $qty=(int)$a['quantity']; $batch=(int)$a['batch_id'];
                $this->db->prepare("UPDATE stock_batches SET quantity_on_hand=quantity_on_hand-?,
                    status=IF(quantity_on_hand-?=0,'depleted','available') WHERE id=?")->execute([$qty,$qty,$batch]);
                $this->db->prepare("INSERT INTO stock_ledger(movement_ref,variant_id,warehouse_id,batch_id,movement_type,
                    quantity_delta,reference_type,reference_id,reason,occurred_at)
                    VALUES(?,?,?,?,'reservation_commit',?,'reservation',?,'Order fulfillment commit',UTC_TIMESTAMP())")
                    ->execute(['reservation-commit:'.$id.':'.$batch,$r['variant_id'],$r['warehouse_id'],$batch,-$qty,$id]);
            }
            $this->db->prepare('UPDATE inventory_balances SET quantity_total=quantity_total-?,quantity_reserved=quantity_reserved-?
                WHERE variant_id=? AND warehouse_id=?')->execute([$r['quantity'],$r['quantity'],$r['variant_id'],$r['warehouse_id']]);
            $this->db->prepare("UPDATE reservations SET status='committed',released_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
            $this->outbox('wms.reservation.committed',['reservation_id'=>(string)$id,'variant_id'=>$r['variant_id'],
                'warehouse_id'=>$r['warehouse_id'],'quantity'=>(int)$r['quantity']]);
            $this->db->commit(); return ['id'=>(string)$id,'status'=>'committed'];
        } catch(Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function expire(int $limit=100): int
    {
        $q=$this->db->prepare("SELECT id FROM reservations WHERE status='active' AND expires_at<=UTC_TIMESTAMP() ORDER BY expires_at,id LIMIT ?");
        $q->bindValue(1,max(1,min(1000,$limit)),PDO::PARAM_INT); $q->execute(); $ids=$q->fetchAll(PDO::FETCH_COLUMN);
        $count=0; foreach($ids as $id) { try { $this->releaseAsExpired((string)$id); $count++; } catch(Throwable $e) { /* retry on next worker pass */ } }
        return $count;
    }

    public function releaseAsExpired(string $id): void
    {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=?'); $q->execute([$id]); $r=$q->fetch();
            if(!$r) { $this->db->commit(); return; }
            $q=$this->db->prepare('SELECT variant_id FROM inventory_balances WHERE variant_id=? AND warehouse_id=? FOR UPDATE');
            $q->execute([$r['variant_id'],$r['warehouse_id']]);
            $q=$this->db->prepare('SELECT * FROM reservations WHERE id=? FOR UPDATE'); $q->execute([$id]); $r=$q->fetch();
            if($r['status']==='active' && strtotime($r['expires_at'].' UTC')<=time()) $this->releaseLocked($r,'expired');
            $this->db->commit();
        } catch(Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }

    public function get(string $id): ?array
    {
        $q=$this->db->prepare('SELECT id,variant_id,warehouse_id,cart_ref,quantity,status,expires_at FROM reservations WHERE id=?');
        $q->execute([$id]); return $q->fetch() ?: null;
    }

    private function releaseLocked(array $r,string $status): void
    {
        $qty=(int)$r['quantity']; $id=(int)$r['id'];
        $q=$this->db->prepare('UPDATE inventory_balances SET quantity_reserved=quantity_reserved-? WHERE variant_id=? AND warehouse_id=? AND quantity_reserved>=?');
        $q->execute([$qty,$r['variant_id'],$r['warehouse_id'],$qty]);
        if ($q->rowCount()!==1) {
            // Keep reservation status and batch allocations unchanged if the balance cannot be released.
            throw new RuntimeException('inventory_reserved_underflow');
        }
        $this->restoreAllocations($id);
        $this->db->prepare('UPDATE reservations SET status=?,released_at=UTC_TIMESTAMP() WHERE id=?')->execute([$status,$id]);
        $this->outbox('wms.reservation.'.$status,['reservation_id'=>(string)$id,'variant_id'=>$r['variant_id'],
            'warehouse_id'=>$r['warehouse_id'],'quantity'=>$qty]);
    }

    private function restoreAllocations(int $reservationId): void
    {
        $q=$this->db->prepare('SELECT batch_id,quantity FROM reservation_batch_allocations WHERE reservation_id=? FOR UPDATE');
        $q->execute([$reservationId]); $rows=$q->fetchAll();
        // Reservation allocations are logical holds; physical batch on-hand is decremented only on commit.
        $this->db->prepare('DELETE FROM reservation_batch_allocations WHERE reservation_id=?')->execute([$reservationId]);
    }

    private function allocateBatches(string $variantId,string $warehouseId,int $quantity,string $strategy): array
    {
        $order=$strategy==='FEFO'
            ? 'CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END,expires_at ASC,received_at ASC,id ASC'
            : 'received_at ASC,id ASC';
        $sql="SELECT id,quantity_on_hand FROM stock_batches WHERE variant_id=? AND warehouse_id=?
            AND status='available' AND quantity_on_hand>0 ".
            ($strategy==='FEFO'?"AND (expires_at IS NULL OR expires_at>=UTC_TIMESTAMP()) ":"").
            "ORDER BY {$order} FOR UPDATE";
        $q=$this->db->prepare($sql); $q->execute([$variantId,$warehouseId]);
        $remaining=$quantity; $alloc=[];
        while($b=$q->fetch()) {
            if($remaining===0) break;
            $take=min($remaining,(int)$b['quantity_on_hand']);
            $alloc[]=['batch_id'=>(int)$b['id'],'quantity'=>$take]; $remaining-=$take;
        }
        if($remaining>0) throw new RuntimeException('insufficient_batch_stock');
        return $alloc;
    }

    private function outbox(string $event,array $payload): void
    {
        $q=$this->db->prepare('INSERT INTO event_outbox(event_type,payload,created_at) VALUES(?,?,UTC_TIMESTAMP())');
        $q->execute([$event,json_encode($payload,JSON_THROW_ON_ERROR)]);
    }

    private function serialize(array $r): array
    { return ['id'=>(string)$r['id'],'status'=>$r['status'],'quantity'=>(int)$r['quantity'],'expires_at'=>$r['expires_at']]; }
}
