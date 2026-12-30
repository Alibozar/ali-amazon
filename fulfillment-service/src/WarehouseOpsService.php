<?php
declare(strict_types=1);
namespace Alibozar\Fulfillment;
use PDO;
use RuntimeException;

/** Warehouse-floor operations for split shipments. Every mutation is transactional. */
final class WarehouseOpsService {
    public function __construct(private PDO $db) {}
    private static function uuid(): string { $b=random_bytes(16); $b[6]=chr((ord($b[6])&15)|64); $b[8]=chr((ord($b[8])&63)|128); $h=bin2hex($b); return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
    private function event(string $aggregate,string $type,array $data): void { $id=self::uuid(); $payload=['event_id'=>$id,'event_type'=>$type,'occurred_at'=>gmdate(DATE_ATOM),'data'=>$data]; $q=$this->db->prepare('INSERT INTO fulfillment_outbox(id,aggregate_id,event_type,routing_key,payload,occurred_at) VALUES(?,?,?,?,?,?)'); $q->execute([$id,$aggregate,$type,$type,json_encode($payload,JSON_THROW_ON_ERROR),gmdate('Y-m-d H:i:s.u')]); }
    private function shipment(string $id): array { $q=$this->db->prepare('SELECT * FROM fulfillment_shipments WHERE id=?'); $q->execute([$id]); $r=$q->fetch(); if(!$r) throw new RuntimeException('shipment_not_found'); return $r; }
    private function task(string $id): array { $q=$this->db->prepare('SELECT * FROM fulfillment_picking_tasks WHERE id=?'); $q->execute([$id]); $r=$q->fetch(); if(!$r) throw new RuntimeException('picking_task_not_found'); return $r; }
    public function createPickingTask(string $shipmentId, string $assignedTo=''): array {
        $s=$this->shipment($shipmentId); $this->db->beginTransaction(); try {
            $q=$this->db->prepare('SELECT * FROM fulfillment_picking_tasks WHERE shipment_id=? FOR UPDATE'); $q->execute([$shipmentId]); $t=$q->fetch();
            if(!$t) { $id=self::uuid(); $now=gmdate('Y-m-d H:i:s.u'); $i=$this->db->prepare("INSERT INTO fulfillment_picking_tasks(id,shipment_id,warehouse_id,status,assigned_to,created_at,updated_at) VALUES(?,?,?,'OPEN',?,?,?)"); $i->execute([$id,$shipmentId,$s['warehouse_id'],$assignedTo?:null,$now,$now]); $t=$this->task($id); $this->event($s['fulfillment_id'],'fulfillment.picking_task.created',['shipment_id'=>$shipmentId,'task_id'=>$id,'warehouse_id'=>$s['warehouse_id']]); }
            $this->db->commit(); return $t;
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    /** A task assigned to a registered staff member may only be worked by that same staff ID. */
    private function assertAssignedWorker(array $task, string $worker): void {
        if ($worker === '') throw new RuntimeException('worker_required');
        $assigned = (string)($task['assigned_to'] ?? '');
        if ($assigned !== '' && !hash_equals($assigned, $worker)) {
            throw new RuntimeException('picking_task_assigned_to_another_worker');
        }
    }
    public function startPicking(string $taskId, string $worker): array {
        $this->db->beginTransaction(); try { $t=$this->task($taskId); $this->assertAssignedWorker($t,$worker); $q=$this->db->prepare('SELECT status FROM fulfillment_picking_tasks WHERE id=? FOR UPDATE'); $q->execute([$taskId]); $status=$q->fetchColumn(); if(!in_array($status,['OPEN','IN_PROGRESS'],true)) throw new RuntimeException('picking_task_not_open'); $now=gmdate('Y-m-d H:i:s.u'); $this->db->prepare("UPDATE fulfillment_picking_tasks SET status='IN_PROGRESS',assigned_to=?,started_at=COALESCE(started_at,?),updated_at=? WHERE id=?")->execute([$worker,$now,$now,$taskId]); $this->db->prepare("UPDATE fulfillment_shipments SET status='PICKING',updated_at=? WHERE id=? AND status='PENDING_PICKING'")->execute([$now,$t['shipment_id']]); $this->event($t['shipment_id'],'fulfillment.picking.started',['task_id'=>$taskId,'shipment_id'=>$t['shipment_id'],'worker'=>$worker]); $this->db->commit(); return $this->task($taskId); } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function scanPick(string $taskId,string $barcode,int $quantity,string $worker): array {
        if($barcode==='' || strlen($barcode)>128 || $quantity<1 || $quantity>10000 || $worker==='') throw new RuntimeException('invalid_pick_scan');
        $this->db->beginTransaction(); try { $t=$this->task($taskId); $this->assertAssignedWorker($t,$worker); if($t['status']!=='IN_PROGRESS') throw new RuntimeException('picking_task_not_in_progress');
            $q=$this->db->prepare('SELECT fi.id,fsi.id AS shipment_item_id,fsi.picked_quantity,fi.barcode,fi.variant_id,fsi.quantity AS shipment_quantity FROM fulfillment_shipment_items fsi JOIN fulfillment_items fi ON fi.id=fsi.fulfillment_item_id WHERE fsi.shipment_id=? AND (fi.barcode=? OR (fi.barcode IS NULL AND fi.variant_id=?)) FOR UPDATE'); $q->execute([$t['shipment_id'],$barcode,$barcode]); $item=$q->fetch(); if(!$item) throw new RuntimeException('barcode_not_found_in_shipment');
            $picked=(int)$item['picked_quantity']; $target=(int)$item['shipment_quantity']; if($picked+$quantity>$target) throw new RuntimeException('pick_quantity_exceeds_shipment_allocation');
            $now=gmdate('Y-m-d H:i:s.u'); $this->db->prepare('UPDATE fulfillment_shipment_items SET picked_quantity=picked_quantity+? WHERE id=?')->execute([$quantity,$item['shipment_item_id']]); $this->db->prepare('INSERT INTO fulfillment_pick_scans(task_id,fulfillment_item_id,barcode,quantity,scanned_by,scanned_at) VALUES(?,?,?,?,?,?)')->execute([$taskId,$item['id'],$barcode,$quantity,$worker,$now]);
            $this->db->commit(); return ['task_id'=>$taskId,'item_id'=>(int)$item['id'],'picked_quantity'=>$picked+$quantity,'required_quantity'=>$target];
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function completePicking(string $taskId, string $worker): array {
        $this->db->beginTransaction(); try { $t=$this->task($taskId); $this->assertAssignedWorker($t,$worker); if($t['status']!=='IN_PROGRESS') throw new RuntimeException('picking_task_not_in_progress');
            $q=$this->db->prepare('SELECT fi.id,fsi.picked_quantity,fsi.quantity FROM fulfillment_shipment_items fsi JOIN fulfillment_items fi ON fi.id=fsi.fulfillment_item_id WHERE fsi.shipment_id=? FOR UPDATE'); $q->execute([$t['shipment_id']]); foreach($q->fetchAll() as $r) if((int)$r['picked_quantity']<(int)$r['quantity']) throw new RuntimeException('picking_incomplete');
            $now=gmdate('Y-m-d H:i:s.u'); $this->db->prepare("UPDATE fulfillment_picking_tasks SET status='COMPLETED',completed_at=?,updated_at=? WHERE id=?")->execute([$now,$now,$taskId]); $this->db->prepare("UPDATE fulfillment_shipments SET status='PICKED',updated_at=? WHERE id=?")->execute([$now,$t['shipment_id']]); $this->event($t['shipment_id'],'fulfillment.picking.completed',['task_id'=>$taskId,'shipment_id'=>$t['shipment_id']]); $this->db->commit(); return $this->task($taskId);
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function createPackage(string $shipmentId,array $dimensions=[]): array {
        $s=$this->shipment($shipmentId); if($s['status']!=='PICKED' && $s['status']!=='PACKING') throw new RuntimeException('shipment_must_be_picked_before_packing');
        foreach(['weight_kg','length_cm','width_cm','height_cm'] as $f) if(isset($dimensions[$f]) && (!is_numeric($dimensions[$f]) || (float)$dimensions[$f]<=0)) throw new RuntimeException('invalid_package_'.$f);
        $this->db->beginTransaction(); try { $lock=$this->db->prepare('SELECT id FROM fulfillment_shipments WHERE id=? FOR UPDATE'); $lock->execute([$shipmentId]); if(!$lock->fetchColumn()) throw new RuntimeException('shipment_not_found'); $q=$this->db->prepare('SELECT COALESCE(MAX(package_number),0)+1 FROM fulfillment_packages WHERE fulfillment_id=?'); $q->execute([$s['fulfillment_id']]); $number=(int)$q->fetchColumn(); $id=self::uuid(); $now=gmdate('Y-m-d H:i:s.u'); $i=$this->db->prepare("INSERT INTO fulfillment_packages(id,fulfillment_id,shipment_id,package_number,status,weight_kg,length_cm,width_cm,height_cm,created_at) VALUES(?,?,?,?,'OPEN',?,?,?,?,?)"); $i->execute([$id,$s['fulfillment_id'],$shipmentId,$number,$dimensions['weight_kg']??null,$dimensions['length_cm']??null,$dimensions['width_cm']??null,$dimensions['height_cm']??null,$now]); $this->db->prepare("UPDATE fulfillment_shipments SET status='PACKING',updated_at=? WHERE id=?")->execute([$now,$shipmentId]); $this->event($s['fulfillment_id'],'fulfillment.package.created',['shipment_id'=>$shipmentId,'package_id'=>$id,'package_number'=>$number]); $this->db->commit(); return ['package_id'=>$id,'shipment_id'=>$shipmentId,'package_number'=>$number,'status'=>'OPEN']; } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function scanPack(string $packageId,string $barcode,int $quantity,string $worker): array {
        if($barcode==='' || $quantity<1 || $worker==='') throw new RuntimeException('invalid_pack_scan'); $this->db->beginTransaction(); try {
            $q=$this->db->prepare('SELECT p.id,p.fulfillment_id,fsi.id AS shipment_item_id,fi.id AS item_id,fsi.packed_quantity,fsi.picked_quantity,fi.barcode,fi.variant_id FROM fulfillment_packages p JOIN fulfillment_shipment_items fsi ON fsi.shipment_id=p.shipment_id JOIN fulfillment_items fi ON fi.id=fsi.fulfillment_item_id WHERE p.id=? AND (fi.barcode=? OR (fi.barcode IS NULL AND fi.variant_id=?)) FOR UPDATE'); $q->execute([$packageId,$barcode,$barcode]); $r=$q->fetch(); if(!$r) throw new RuntimeException('barcode_not_found_for_package'); if((int)$r['picked_quantity']-(int)$r['packed_quantity']<$quantity) throw new RuntimeException('pack_quantity_exceeds_picked_quantity');
            $now=gmdate('Y-m-d H:i:s.u'); $this->db->prepare('UPDATE fulfillment_shipment_items SET packed_quantity=packed_quantity+? WHERE id=?')->execute([$quantity,$r['shipment_item_id']]); $this->db->prepare('INSERT INTO fulfillment_package_items(package_id,fulfillment_item_id,shipment_item_id,quantity,created_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity)')->execute([$packageId,$r['item_id'],$r['shipment_item_id'],$quantity,$now]); $this->db->prepare('INSERT INTO fulfillment_pack_scans(package_id,fulfillment_item_id,shipment_item_id,barcode,quantity,scanned_by,scanned_at) VALUES(?,?,?,?,?,?,?)')->execute([$packageId,$r['item_id'],$r['shipment_item_id'],$barcode,$quantity,$worker,$now]); $this->db->commit(); return ['package_id'=>$packageId,'item_id'=>(int)$r['item_id'],'packed_quantity'=>(int)$r['packed_quantity']+$quantity];
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function completePacking(string $shipmentId): array {
        $this->db->beginTransaction(); try { $s=$this->shipment($shipmentId); $q=$this->db->prepare('SELECT fi.id,fsi.packed_quantity,fsi.quantity FROM fulfillment_shipment_items fsi JOIN fulfillment_items fi ON fi.id=fsi.fulfillment_item_id WHERE fsi.shipment_id=? FOR UPDATE'); $q->execute([$shipmentId]); foreach($q->fetchAll() as $r) if((int)$r['packed_quantity']<(int)$r['quantity']) throw new RuntimeException('packing_incomplete');
            $p=$this->db->prepare("SELECT COUNT(*) FROM fulfillment_packages WHERE shipment_id=? AND status='OPEN'"); $p->execute([$shipmentId]); if((int)$p->fetchColumn()<1) throw new RuntimeException('package_required'); $now=gmdate('Y-m-d H:i:s.u'); $this->db->prepare("UPDATE fulfillment_packages SET status='SEALED' WHERE shipment_id=? AND status='OPEN'")->execute([$shipmentId]); $this->db->prepare("UPDATE fulfillment_shipments SET status='PACKED',updated_at=? WHERE id=?")->execute([$now,$shipmentId]); $this->event($s['fulfillment_id'],'fulfillment.packing.completed',['shipment_id'=>$shipmentId]); $this->db->commit(); return ['shipment_id'=>$shipmentId,'status'=>'PACKED'];
        } catch(\Throwable $e) { if($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
}
